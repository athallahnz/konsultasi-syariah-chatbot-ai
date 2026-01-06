from __future__ import annotations

from dotenv import load_dotenv
load_dotenv()

import os
import json
import re
import time
import traceback
from collections import deque
from typing import Optional, List, Any, Dict

from fastapi import FastAPI, Request, Header, HTTPException, Depends
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field
from sqlalchemy import text

from .db import SessionLocal
from .rag.embedder import OllamaEmbedder
from .rag.generator import generate_answer
from .rag.chunker import make_document_content, chunk_text
from .rag.retriever import retrieve_top_chunks
from .rag.prompt_resume import build_resume_prompt


print("CHAT_VERSION: LLM_RESUME_V3")

# =========================================================
# App Initialization
# =========================================================
app = FastAPI(title="Konsultasi Syariah RAG", version="1.0.0")


# =========================================================
# Global Exception Handler
# =========================================================
@app.exception_handler(Exception)
async def unhandled_exception_handler(request: Request, exc: Exception):
    return JSONResponse(
        status_code=500,
        content={
            "ok": False,
            "error": str(exc),
            "traceback": traceback.format_exc().splitlines()[-30:],
        },
    )


# =========================================================
# Auth Guard (must be defined before route decorators)
# =========================================================
def verify_bearer(authorization: str | None = Header(default=None)):
    api_key = os.getenv("RAG_API_KEY")
    if not api_key:
        raise HTTPException(status_code=500, detail="RAG_API_KEY not set")

    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(status_code=401, detail="Missing Authorization Bearer")

    token = authorization.split(" ", 1)[1].strip()
    if token != api_key:
        raise HTTPException(status_code=403, detail="Invalid API key")


# =========================================================
# Middleware
# =========================================================
app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://127.0.0.1:8000", "http://localhost:8000"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


# =========================================================
# Embedder singleton
# =========================================================
_embedder: OllamaEmbedder | None = None

def get_embedder() -> OllamaEmbedder:
    global _embedder
    if _embedder is None:
        _embedder = OllamaEmbedder()
    return _embedder


# =========================================================
# Robust JSON parser
# =========================================================
def safe_parse_json(raw: str) -> Optional[Dict[str, Any]]:
    if not raw:
        return None

    s = raw.strip()

    if s.startswith("```"):
        s = re.sub(r"^```(?:json)?\s*", "", s.strip(), flags=re.IGNORECASE)
        s = re.sub(r"\s*```$", "", s.strip())

    try:
        parsed = json.loads(s)
        if isinstance(parsed, dict):
            return parsed
    except Exception:
        pass

    i = s.find("{")
    j = s.rfind("}")
    if i == -1 or j == -1 or j <= i:
        return None

    cand = s[i : j + 1].strip()
    try:
        parsed = json.loads(cand)
        if isinstance(parsed, dict):
            return parsed
    except Exception:
        return None

    return None


# =========================================================
# Copy-paste guard helpers
# =========================================================
def normalize_text(s: str) -> str:
    s = (s or "").lower()
    s = s.replace("jawaban:", "").replace("rujukan:", "").replace("sumber:", "")
    s = re.sub(r"\s+", " ", s).strip()
    return s

def has_forbidden_markers(s: str) -> bool:
    t = (s or "").lower()
    forbidden = ["jawaban:", "rujukan:", "sumber:", "- ustadz"]
    return any(f in t for f in forbidden)

def looks_like_copypaste(answer: str, contexts: List[dict]) -> bool:
    if has_forbidden_markers(answer):
        return True

    a = normalize_text(answer)

    for c in contexts:
        src = normalize_text(c.get("answer") or c.get("chunk_text") or "")
        if not src:
            continue

        if len(src) >= 120:
            pieces = [src[:60], src[len(src)//2 : len(src)//2 + 60], src[-60:]]
        else:
            pieces = [src[:60]]

        for p in pieces:
            if p and p in a:
                return True

    return False


# =========================================================
# Natural fallback (no raw DB copypaste)
# =========================================================
_ARABIC_BLOCK_RE = re.compile(r"[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF]+")

def normalize_text_id(s: str) -> str:
    if not s:
        return ""
    s = s.replace("\r\n", "\n").replace("\r", "\n")
    s = s.replace('""', '"')
    s = re.sub(r"[ \t]+", " ", s)
    s = re.sub(r"\n{3,}", "\n\n", s)
    s = re.sub(r"\bhttps?://\S+\b", "", s)

    lines = []
    for ln in s.split("\n"):
        ln = ln.strip()
        if not ln:
            continue
        if ln.strip("-–—") == "":
            continue
        lines.append(ln)

    return "\n".join(lines).strip()

def split_sentences_id(text: str) -> List[str]:
    text = normalize_text_id(text)
    if not text:
        return []
    text = text.replace("…", ".")
    parts = re.split(r"(?<=[\.\!\?])\s+|\n+", text)

    sents = []
    for p in parts:
        p = p.strip()
        if len(p) < 20:
            continue
        sents.append(p)
    return sents

def score_sentences(question: str, sentences: List[str]) -> List[tuple[float, str]]:
    q = normalize_text_id(question).lower()
    q_tokens = set(re.findall(r"[a-zA-Z0-9\u00C0-\u024F]+", q))
    q_tokens = {t for t in q_tokens if len(t) >= 3}

    scored: List[tuple[float, str]] = []
    for s in sentences:
        sl = s.lower()
        s_tokens = set(re.findall(r"[a-zA-Z0-9\u00C0-\u024F]+", sl))
        s_tokens = {t for t in s_tokens if len(t) >= 3}

        overlap = len(q_tokens & s_tokens)

        arabic_len = sum(len(m.group(0)) for m in _ARABIC_BLOCK_RE.finditer(s))
        arabic_penalty = min(0.8, arabic_len / 120)

        length_penalty = min(0.6, max(0, (len(s) - 260)) / 400)

        score = overlap * 1.0 - arabic_penalty - length_penalty
        scored.append((score, s))

    scored.sort(key=lambda x: x[0], reverse=True)
    return scored

def build_natural_summary(question: str, context_text: str, max_points: int = 3) -> Dict[str, Any]:
    ctx = normalize_text_id(context_text)
    sents = split_sentences_id(ctx)
    if not sents:
        return {"answer": "Rujukan ditemukan, tetapi kontennya tidak cukup jelas untuk diringkas dengan aman.", "key_points": []}

    ranked = score_sentences(question, sents)

    picked: List[str] = []
    for _, s in ranked:
        if len(picked) >= max_points:
            break
        if len(s) > 320:
            continue
        arabic_len = sum(len(m.group(0)) for m in _ARABIC_BLOCK_RE.finditer(s))
        if arabic_len > 40:
            continue
        picked.append(s)

    if not picked:
        picked = [sents[0][:280].rstrip() + ("…" if len(sents[0]) > 280 else "")]

    key_points = []
    for s in picked:
        kp = re.sub(r"^(assalamu'alaikum|wa'alaikumsalam|saudaraku)[^a-zA-Z0-9]+", "", s, flags=re.I).strip()
        kp = kp.strip('"').strip()
        if kp and kp not in key_points:
            key_points.append(kp)

    answer = (
        "Berdasarkan rujukan yang tersedia, inti penjelasannya adalah:\n"
        + "\n".join([f"- {kp}" for kp in key_points[:max_points]])
    )

    return {"answer": answer.strip(), "key_points": key_points[:5]}

def build_fallback_answer_natural(question: str, contexts: List[dict]) -> Dict[str, Any]:
    if not contexts:
        return {"answer": "Belum ada rujukan yang relevan.", "key_points": []}

    top = contexts[0] or {}
    raw_text = (top.get("answer") or top.get("chunk_text") or top.get("content") or "").strip()

    summary = build_natural_summary(question, raw_text, max_points=3)

    final_text = "\n\n".join(
        [
            "Baik, berikut ringkasannya berdasarkan rujukan yang tersedia:",
            summary["answer"],
            "Semoga bermanfaat. Jika Anda ingin, tuliskan konteks lebih spesifik agar saya bisa bantu lebih tepat.",
        ]
    ).strip()

    return {"answer": final_text, "key_points": summary.get("key_points", [])}


# =========================================================
# Strong session anti-repeat (TTL 30 min + history 3)
# =========================================================
SESSION_TTL_SECONDS = 30 * 60
SESSION_HISTORY_SIZE = 3
_SESSION_STATE: Dict[str, Dict[str, Any]] = {}

def _now_ts() -> float:
    return time.time()

def _get_session_state(session_id: str) -> Dict[str, Any]:
    if not session_id:
        session_id = "__no_session__"

    st = _SESSION_STATE.get(session_id)
    now = _now_ts()

    if not st:
        st = {
            "updated_at": now,
            "last_intent": "",
            "last_text": "",
            "history": deque(maxlen=SESSION_HISTORY_SIZE),
        }
        _SESSION_STATE[session_id] = st
        return st

    if (now - float(st.get("updated_at", 0))) > SESSION_TTL_SECONDS:
        st = {
            "updated_at": now,
            "last_intent": "",
            "last_text": "",
            "history": deque(maxlen=SESSION_HISTORY_SIZE),
        }
        _SESSION_STATE[session_id] = st
        return st

    hist = st.get("history")
    if not isinstance(hist, deque):
        st["history"] = deque(list(hist or []), maxlen=SESSION_HISTORY_SIZE)

    return st

def _cleanup_sessions(max_sessions: int = 2000):
    now = _now_ts()
    expired = []
    for sid, st in _SESSION_STATE.items():
        if (now - float(st.get("updated_at", 0))) > SESSION_TTL_SECONDS:
            expired.append(sid)
    for sid in expired:
        _SESSION_STATE.pop(sid, None)

    if len(_SESSION_STATE) > max_sessions:
        items = sorted(_SESSION_STATE.items(), key=lambda kv: float(kv[1].get("updated_at", 0)))
        to_remove = len(_SESSION_STATE) - max_sessions
        for i in range(to_remove):
            _SESSION_STATE.pop(items[i][0], None)

def pick_non_repeating(session_id: str, intent_key: str, options: List[str]) -> str:
    st = _get_session_state(session_id)
    recent = {re.sub(r"\s+", " ", (x or "")).strip() for x in list(st["history"])}

    for opt in options:
        cand = re.sub(r"\s+", " ", (opt or "")).strip()
        if cand and cand not in recent:
            return opt

    return options[0] if options else ""

def save_session_reply(session_id: str, intent_key: str, text: str):
    st = _get_session_state(session_id)
    st["last_intent"] = intent_key
    st["updated_at"] = _now_ts()
    st["last_text"] = text or ""
    st["history"].append(text or "")


# =========================================================
# Unified Intent Router (ID / EN / AR)
# =========================================================
ARABIC_RE = re.compile(r"[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF]")
LATIN_RE  = re.compile(r"[A-Za-z]")

def detect_lang(text: str) -> str:
    t = (text or "").strip()
    if not t:
        return "id"
    if ARABIC_RE.search(t):
        return "ar"

    tl = t.lower()
    en_hits = 0
    for w in ["hello", "hi", "thanks", "please", "can you", "help", "what is", "how to", "explain"]:
        if w in tl:
            en_hits += 1
    if en_hits >= 1 and LATIN_RE.search(t):
        return "en"
    return "id"

def normalize_for_intent(text: str) -> str:
    t = (text or "").lower()
    t = t.replace("’", "'")
    t = re.sub(r"[^a-z\u0600-\u06FF\s]", " ", t)
    t = re.sub(r"\s+", " ", t).strip()
    return t

def normalize_common_salam_typos(t: str) -> str:
    if not t:
        return t
    t = re.sub(r"\basslamualaikum\b", "assalamu alaikum", t)
    t = re.sub(r"\baslamualaikum\b", "assalamu alaikum", t)
    t = re.sub(r"\bassalamuallaikum\b", "assalamu alaikum", t)
    t = re.sub(r"\bassalamualaikum\b", "assalamu alaikum", t)
    t = re.sub(r"\bslm\b", "salam", t)
    t = re.sub(r"\basslm\b", "assalamu alaikum", t)
    return t

def normalize_common_thanks_typos(t: str) -> str:
    if not t:
        return t

    # “terimakasih” -> “terima kasih”
    t = re.sub(r"\bterimakasih\b", "terima kasih", t)
    t = re.sub(r"\btrimakasih\b", "terima kasih", t)
    t = re.sub(r"\btrmksh\b", "terima kasih", t)
    t = re.sub(r"\bmakasih\b", "terima kasih", t)
    t = re.sub(r"\bmksh\b", "terima kasih", t)
    t = re.sub(r"\bthx\b", "thanks", t)
    t = re.sub(r"\bty\b", "thanks", t)

    # “jazakumullah” -> “jazakallahu”
    t = re.sub(r"\bjazakumullah\b", "jazakallahu", t)
    t = re.sub(r"\bjazakallah\b", "jazakallahu", t)
    t = re.sub(r"\bjzk\b", "jazakallahu", t)

    return t

SALAM_ANY_RE = re.compile(
    r"\b("
    r"salam"
    r"|ass?alamu\s*alaikum"
    r"|asslamualaikum"
    r"|wa\s*alaikum\s*salam"
    r"|السلام\s*عليكم"
    r"|وعليكم\s*السلام"
    r")\b",
    flags=re.IGNORECASE
)
CASUAL_GREETING_RE = re.compile(r"\b(hai|halo|hello|hi|hey)\b", flags=re.IGNORECASE)
THANKS_RE = re.compile(
    r"\b("
    r"makasih|mksh|trmksh|trimakasih|terimakasih|terima\s*kasih|"
    r"thanks|thank\s*you|thx|ty|"
    r"jazakallahu|jazaakallahu|jazakallah|jazakumullah|"
    r"jazakallah\s*khair|jazakallah\s*khairan|"
    r"barakallahu\s*fiik|بارك الله فيك|"
    r"جزاك الله|جزاكم الله"
    r")\b",
    flags=re.IGNORECASE
)

PERMISSION_RE = re.compile(
    r"\b("
    r"saya\s*mau\s*tanya|"
    r"mau\s*tanya|"
    r"ingin\s*(tanya|bertanya)|"
    r"boleh( tidak)?|"
    r"bisa( bantu)?|"
    r"mau\s*konsultasi|"
    r"minta\s*tolong|"
    r"izin\s*bertanya"
    r")\b",
    flags=re.IGNORECASE
)

GENERAL_CUES_RE = re.compile(r"\b(apa itu|jelaskan|pengertian|tentang|gambaran umum)\b|\b(islam|iman|ihsan|syariah|akhlak)\b$", flags=re.IGNORECASE)
REFLECTIVE_CUES_RE = re.compile(r"\b(makna|arti|hikmah|tujuan|kenapa|mengapa)\b|\b(kehidupan|takdir|ujian|hati|rezeki)\b", flags=re.IGNORECASE)

EN_GENERAL_RE = re.compile(r"\b(what is|explain|definition|overview|about)\b", flags=re.IGNORECASE)
EN_REFLECTIVE_RE = re.compile(r"\b(meaning|wisdom|purpose|why|life|destiny|trial|faith)\b", flags=re.IGNORECASE)

AR_GENERAL_RE = re.compile(r"(ما هو|اشرح|تعريف|نبذة)", flags=re.IGNORECASE)
AR_REFLECTIVE_RE = re.compile(r"(معنى|حكمة|غاية|لماذا|الحياة|القدر|ابتلاء)", flags=re.IGNORECASE)

SPECIFIC_CUES_RE = re.compile(
    r"\b(qs|surah|surat|ayat|hadits|hadis|dalil|fiqih|fikih|hukum|fatwa)\b|"
    r"\b\d{1,3}\s*:\s*\d{1,3}\b",
    flags=re.IGNORECASE
)

def greeting_confidence(text_norm: str) -> str:
    tokens = text_norm.split()
    if len(tokens) <= 3 and (SALAM_ANY_RE.search(text_norm) or CASUAL_GREETING_RE.search(text_norm) or THANKS_RE.search(text_norm)):
        return "short"
    return "warm"

def greeting_kind(qn: str) -> str | None:
    if SALAM_ANY_RE.search(qn):
        return "salam"
    if THANKS_RE.search(qn):
        return "thanks"
    if CASUAL_GREETING_RE.search(qn):
        return "casual"
    return None

def closing_variants(lang: str) -> List[str]:
    if lang == "en":
        return [
            "You’re welcome. I hope this helps.",
            "You’re welcome. May Allah grant you ease and clarity.",
            "Glad I could help. Feel free to ask if you have more questions.",
            "May this be beneficial. Let me know if you’d like to continue.",
        ]
    if lang == "ar":
        return [
            "العفو، بارك الله فيك.",
            "جزاكم الله خيرًا، نفعكم الله.",
            "أسأل الله أن ينفعك بهذا الجواب.",
            "وفقك الله، وإن أحببت يمكنك المتابعة بالسؤال.",
        ]
    return [
        "Sama-sama. Semoga bermanfaat.",
        "Sama-sama. Semoga Allah memberi kemudahan dan keberkahan.",
        "Alhamdulillah, semoga jawabannya membantu.",
        "Baik, semoga Allah memberi kejelasan dan ketenangan.",
        "InsyaAllah bermanfaat. Jika masih ada yang ingin ditanyakan, silakan.",
        "Jazakumullahu khairan. Semoga Allah membalas dengan kebaikan.",
    ]

def template_greeting(kind: str, lang: str, mode: str) -> str:
    if lang == "ar":
        if kind == "salam":
            return "وعليكم السلام ورحمة الله وبركاته." if mode == "short" else (
                "وعليكم السلام ورحمة الله وبركاته.\n\n"
                "مرحبًا بك. اكتب سؤالك مع شيءٍ من السياق، وسأحاول المساعدة اعتمادًا على المراجع المتاحة."
            )
        return "مرحبًا." if mode == "short" else (
            "مرحبًا.\n\n"
            "اكتب سؤالك في أي موضوع متعلق بالإسلام، وسأحاول المساعدة اعتمادًا على المراجع المتاحة."
        )

    if lang == "en":
        if kind == "salam":
            return "Wa alaykum assalam wa rahmatullahi wa barakatuh." if mode == "short" else (
                "Wa alaykum assalam wa rahmatullahi wa barakatuh.\n\n"
                "I’m here to help with Islamic consultation in a careful, reference-based way. "
                "Share your question and a bit of context, and I’ll respond based on available references."
            )
        return "Hi." if mode == "short" else (
            "Hi.\n\n"
            "Feel free to ask your question. If you add brief context, I can respond more accurately based on available references."
        )

    # Indonesian
    if kind == "salam":
        return "Wa’alaikumussalam warahmatullahi wabarakatuh." if mode == "short" else (
            "Wa’alaikumussalam warahmatullahi wabarakatuh.\n\n"
            "Silakan, saya siap membantu Anda berkonsultasi seputar persoalan keislaman. "
            "Tuliskan pertanyaan Anda dan tambahkan sedikit konteks (situasi, yang membuat ragu, dan apa yang ingin dipastikan)."
        )
    return "Halo." if mode == "short" else (
        "Halo.\n\n"
        "Silakan sampaikan pertanyaan Anda. Jika ada konteks singkat, itu membantu saya mengarahkan jawaban lebih tepat."
    )

def template_general(lang: str) -> str:
    if lang == "ar":
        return (
            "في العلوم الإسلامية، فهم أي مسألة يكون عادةً بمراعاة السياق والمقصد وشرح العلماء بصورة كاملة.\n\n"
            "فضلاً اذكر سؤالك بشكل أدق مع شيء من السياق، وسأحاول المساعدة اعتمادًا على المراجع المتاحة."
        )
    if lang == "en":
        return (
            "In Islamic scholarship, topics are usually understood by considering context, intent, and complete explanations from scholars.\n\n"
            "Could you restate your question more specifically and add brief context? I’ll try to help based on available references."
        )
    return (
        "Dalam khazanah keilmuan Islam, suatu pembahasan umumnya dipahami dengan melihat konteks, tujuan, dan penjelasan yang utuh.\n\n"
        "Boleh tuliskan pertanyaan Anda lebih spesifik (apa yang terjadi, apa yang ingin dipastikan, dan bagian mana yang membuat ragu)."
    )

def template_reflective(lang: str) -> str:
    if lang == "ar":
        return (
            "في الإسلام هناك دعوة للتفكر في معاني الحياة والحكمة من الابتلاءات، مع مراعاة السياق والمقاصد.\n\n"
            "إن أحببت، اذكر سؤالك بصورة أوضح مع ما تمرّ به، وسأحاول توجيه الإجابة اعتمادًا على المراجع المتاحة."
        )
    if lang == "en":
        return (
            "Islam encourages reflection on meaning, wisdom, and purpose—while keeping context and intent in mind.\n\n"
            "If you share your question more specifically (and a little context), I’ll try to respond based on available references."
        )
    return (
        "Dalam Islam, banyak hal mengajak kita untuk merenung tentang makna, hikmah, dan tujuan—dengan tetap memperhatikan konteks.\n\n"
        "Jika Anda ceritakan sedikit konteks dan pertanyaan spesifiknya, insyaAllah saya bantu menjawab berdasarkan rujukan yang tersedia."
    )

def permission_variants(lang: str) -> List[str]:
    if lang == "en":
        return [
            "Of course. Please go ahead—what would you like to ask?",
            "Sure. Share your question, and add a little context if you can.",
        ]
    if lang == "ar":
        return [
            "تفضل، يمكنك طرح سؤالك.",
            "نعم، تفضل بالسؤال. إن أمكن اذكر شيئًا من السياق.",
        ]
    return [
        "Silakan, tentu boleh. Apa yang ingin Anda tanyakan?",
        "Boleh, silakan. Tuliskan pertanyaannya, dan jika ada konteks singkat akan membantu.",
    ]

def general_variants(lang: str) -> List[str]:
    if lang == "en":
        return [
            template_general(lang),
            "Sure. Please make your question more specific and add brief context so I can help accurately.",
        ]
    if lang == "ar":
        return [
            template_general(lang),
            "نعم. فضلاً اجعل سؤالك أكثر تحديدًا مع سياق مختصر حتى أساعدك بدقة.",
        ]
    return [
        template_general(lang),
        "Boleh. Agar saya bisa membantu dengan tepat, tuliskan pertanyaannya lebih spesifik dan sertakan konteks singkat.",
    ]

def is_too_general(question_norm: str, lang: str) -> bool:
    if SPECIFIC_CUES_RE.search(question_norm):
        return False
    tokens = question_norm.split()
    if len(tokens) <= 4:
        return True
    if lang == "en":
        return bool(EN_GENERAL_RE.search(question_norm))
    if lang == "ar":
        return bool(AR_GENERAL_RE.search(question_norm))
    return bool(GENERAL_CUES_RE.search(question_norm))

def is_reflective(question_norm: str, lang: str) -> bool:
    if lang == "en":
        return bool(EN_REFLECTIVE_RE.search(question_norm))
    if lang == "ar":
        return bool(AR_REFLECTIVE_RE.search(question_norm))
    return bool(REFLECTIVE_CUES_RE.search(question_norm))

def route_intent(question: str, session_id: str) -> Dict[str, Any] | None:
    q_raw = (question or "").strip()
    if not q_raw:
        return None

    if int(_now_ts()) % 60 == 0:
        _cleanup_sessions()

    lang = detect_lang(q_raw)
    qn = normalize_common_salam_typos(normalize_for_intent(q_raw))
    qn = normalize_common_thanks_typos(qn)

    # 0) Permission intent
    if PERMISSION_RE.search(qn):
        ans = pick_non_repeating(session_id, "permission", permission_variants(lang))
        save_session_reply(session_id, "permission", ans)
        return {"abstain": False, "answer": ans, "confidence": "tinggi", "citations": [], "debug": {"mode": "intent:permission", "lang": lang}}

    # 1) Greetings / Thanks
    kind = greeting_kind(qn)
    if kind:
        if kind == "thanks":
            ans = pick_non_repeating(session_id, "closing", closing_variants(lang))
            if lang == "id" and len((q_raw or "").split()) <= 2:
                ans = ans + " Jika ingin lanjut, silakan tuliskan pertanyaan Anda."

            save_session_reply(session_id, "closing", ans)
            return {"abstain": False, "answer": ans, "confidence": "tinggi", "citations": [], "debug": {"mode": "intent:closing", "lang": lang}}

        mode = greeting_confidence(qn)
        ans = template_greeting(kind, lang, mode)

        st = _get_session_state(session_id)
        if st["last_text"].strip() == ans.strip() and mode == "short":
            ans = template_greeting(kind, lang, "warm")

        save_session_reply(session_id, f"greeting:{kind}:{mode}", ans)
        return {"abstain": False, "answer": ans, "confidence": "tinggi", "citations": [], "debug": {"mode": f"intent:greeting:{kind}:{mode}", "lang": lang}}

    # 2) Reflective
    if is_reflective(qn, lang):
        ans = template_reflective(lang)
        st = _get_session_state(session_id)
        if st["last_text"].strip() == ans.strip():
            if lang == "id":
                ans += "\n\nJika Anda mau, tambahkan satu kalimat konteks agar saya bisa mengarahkan dengan lebih tepat."
            elif lang == "en":
                ans += "\n\nIf you add one line of context, I can respond more precisely."
            else:
                ans += "\n\nاذكر سطرًا من السياق وسأحاول التوجيه بدقة أكبر."

        save_session_reply(session_id, "reflective", ans)
        return {"abstain": False, "answer": ans, "confidence": "tinggi", "citations": [], "debug": {"mode": "intent:reflective", "lang": lang}}

    # 3) Too general
    if is_too_general(qn, lang):
        ans = pick_non_repeating(session_id, "general", general_variants(lang))
        save_session_reply(session_id, "general", ans)
        return {"abstain": False, "answer": ans, "confidence": "tinggi", "citations": [], "debug": {"mode": "intent:general", "lang": lang}}

    return None


# =========================================================
# Schemas
# =========================================================
class ChatReq(BaseModel):
    session_id: str
    user_id: int | None = None
    question: str
    top_k: int = 15
    min_score: float = 0.40

class KBRow(BaseModel):
    id: str
    question: str
    answer: str
    ustadz: Optional[str] = ""
    category: Optional[str] = ""
    tags: Optional[str] = ""
    url: Optional[str] = ""
    sheet: Optional[str] = ""  # nama sheet (kategori), dikirim Laravel

class ImportBatchReq(BaseModel):
    mode: str = Field(default="upsert", pattern="^(upsert|rebuild)$")
    rows: List[KBRow]
    rebuild_first: bool = False


# =========================================================
# Basic routes
# =========================================================
@app.get("/")
def root():
    return {"service": "Konsultasi Syariah RAG", "ok": True}

@app.get("/health")
def health():
    return {"ok": True}


# =========================================================
# Import batch
# =========================================================
@app.post("/v1/index/import-batch")
def import_batch(req: ImportBatchReq, _=Depends(verify_bearer)):
    db = SessionLocal()
    processed, skipped, errors = 0, 0, []

    try:
        if req.rebuild_first:
            db.execute(text("TRUNCATE TABLE qa_chunks RESTART IDENTITY CASCADE"))
            db.execute(text("TRUNCATE TABLE qa_documents RESTART IDENTITY CASCADE"))
            db.commit()

        for r in req.rows:
            try:
                q = (r.question or "").strip()
                a = (r.answer or "").strip()
                if not q or not a:
                    skipped += 1
                    continue

                sheet_category = (r.sheet or "").strip() or (r.category or "").strip() or "General"
                source_id = f"{sheet_category}:{str(r.id)}"

                ustadz = (r.ustadz or "").strip()
                category = (r.category or "").strip() or sheet_category
                tags = (r.tags or "").strip()
                url = (r.url or "").strip()

                content = make_document_content({
                    "question": q,
                    "answer": a,
                    "ustadz": ustadz,
                    "category": category,
                    "tags": tags,
                })

                doc_id = db.execute(
                    text("SELECT id FROM qa_documents WHERE source_id=:sid"),
                    {"sid": source_id},
                ).scalar()

                if not doc_id:
                    doc_id = db.execute(text("""
                        INSERT INTO qa_documents
                        (id, source_id, question, answer, content, ustadz, category, tags, url, created_at, updated_at)
                        VALUES (gen_random_uuid(), :sid, :q, :a, :c, :u, :cat, :t, :url, now(), now())
                        RETURNING id
                    """), {
                        "sid": source_id, "q": q, "a": a, "c": content,
                        "u": ustadz, "cat": category, "t": tags, "url": url
                    }).scalar()
                else:
                    db.execute(text("""
                        UPDATE qa_documents
                        SET question=:q, answer=:a, content=:c, ustadz=:u, category=:cat, tags=:t, url=:url, updated_at=now()
                        WHERE id=:id
                    """), {
                        "id": doc_id, "q": q, "a": a, "c": content,
                        "u": ustadz, "cat": category, "t": tags, "url": url
                    })

                db.execute(text("DELETE FROM qa_chunks WHERE document_id=:id"), {"id": doc_id})

                for i, ch in enumerate(chunk_text(content)):
                    emb = get_embedder().embed(ch)
                    db.execute(text("""
                        INSERT INTO qa_chunks
                        (id, document_id, chunk_order, chunk_text, meta, embedding, created_at, updated_at)
                        VALUES (gen_random_uuid(), :doc, :ord, :txt, CAST(:meta AS jsonb), :emb, now(), now())
                    """), {
                        "doc": doc_id,
                        "ord": i,
                        "txt": ch,
                        "meta": json.dumps({
                            "source_id": source_id,
                            "ustadz": ustadz,
                            "category": category,
                            "tags": tags,
                            "url": url,
                        }),
                        "emb": emb,
                    })

                processed += 1

            except Exception as e:
                db.rollback()
                errors.append(str(e))

        db.commit()
        return {"ok": True, "processed": processed, "skipped": skipped, "errors": errors[:20]}

    finally:
        db.close()


# =========================================================
# Chat endpoint
# =========================================================
@app.post("/v1/chat")
def chat(req: ChatReq, _=Depends(verify_bearer)):
    db = SessionLocal()
    try:
        q = (req.question or "").strip()
        if not q:
            return {"abstain": True, "answer": "Pertanyaan kosong.", "citations": []}

        # 0) Intent router (greeting/general/reflective/permission/closing)
        routed = route_intent(q, req.session_id)
        if routed:
            return routed

        # 1) RAG retrieval
        qemb = get_embedder().embed(q)
        rows = retrieve_top_chunks(db, qemb, top_k=req.top_k)

        if not rows:
            return {"abstain": True, "answer": "Belum ada rujukan yang relevan.", "citations": []}

        best_score = 1.0 - float(rows[0]["distance"])
        if best_score < req.min_score:
            return {"abstain": True, "answer": "Belum ada rujukan yang cukup kuat.", "citations": []}

        primary_category = rows[0].get("category")
        contexts, citations, seen = [], [], set()

        for r in rows:
            if primary_category and r.get("category") != primary_category:
                continue

            sid = r["source_id"]
            if sid in seen:
                continue
            seen.add(sid)

            contexts.append(dict(r))
            citations.append({
                "qa_id": sid,
                "ustadz": r.get("ustadz"),
                "category": r.get("category"),
                "tags": r.get("tags"),
                "url": r.get("url"),
                "score": 1.0 - float(r["distance"]),
            })

            if len(contexts) >= 4:
                break

        # 2) LLM summarize
        prompts = build_resume_prompt(q, contexts)
        raw = generate_answer(prompts["system"], prompts["user"]).strip()
        data = safe_parse_json(raw)

        # A) JSON parse failed -> fallback natural
        if not data:
            fb = build_fallback_answer_natural(q, contexts)
            return {
                "abstain": False,
                "answer": fb["answer"],
                "key_points": fb.get("key_points", []),
                "confidence": "rendah",
                "citations": citations,
                "debug": {
                    "best_score": best_score,
                    "mode": "fallback_natural_summary",
                    "reason": "llm_json_parse_failed",
                    "raw_head": raw[:500],
                },
            }

        # B) LLM abstain -> fallback natural
        if data.get("abstain") is True:
            fb = build_fallback_answer_natural(q, contexts)
            return {
                "abstain": False,
                "answer": fb["answer"],
                "key_points": fb.get("key_points", []),
                "confidence": "rendah",
                "citations": citations,
                "debug": {
                    "best_score": best_score,
                    "mode": "fallback_natural_summary",
                    "reason": "llm_abstain_but_context_exists",
                    "raw_head": raw[:500],
                },
            }

        greeting = (data.get("greeting") or "").strip()
        answer = (data.get("answer") or "").strip()
        closing = (data.get("closing") or "").strip()

        # C) Empty answer -> fallback natural
        if not answer:
            fb = build_fallback_answer_natural(q, contexts)
            return {
                "abstain": False,
                "answer": fb["answer"],
                "key_points": fb.get("key_points", []),
                "confidence": "rendah",
                "citations": citations,
                "debug": {
                    "best_score": best_score,
                    "mode": "fallback_natural_summary",
                    "reason": "llm_empty_answer",
                    "raw_head": raw[:500],
                },
            }

        # D) Copypaste guard + retry once
        if looks_like_copypaste(answer, contexts):
            q2 = (
                q
                + "\n\nINSTRUKSI TAMBAHAN: Parafrase total. "
                  "Output harus JSON valid tanpa markdown. "
                  "Jangan gunakan kata 'Jawaban:' atau 'Rujukan:'. "
                  "Jangan menyalin kalimat sumber."
            )
            prompts2 = build_resume_prompt(q2, contexts)
            raw2 = generate_answer(prompts2["system"], prompts2["user"]).strip()
            data2 = safe_parse_json(raw2)

            if data2 and not data2.get("abstain"):
                g2 = (data2.get("greeting") or "").strip()
                a2 = (data2.get("answer") or "").strip()
                c2 = (data2.get("closing") or "").strip()

                if a2 and not looks_like_copypaste(a2, contexts):
                    final_text2 = "\n\n".join([p for p in [g2, a2, c2] if p]).strip()
                    return {
                        "abstain": False,
                        "answer": final_text2,
                        "key_points": data2.get("key_points", []),
                        "confidence": data2.get("confidence", "sedang"),
                        "citations": citations,
                        "debug": {
                            "best_score": best_score,
                            "mode": "llm_grounded_resume_retry",
                            "raw_head": raw2[:500],
                        },
                    }

            fb = build_fallback_answer_natural(q, contexts)
            return {
                "abstain": False,
                "answer": fb["answer"],
                "key_points": fb.get("key_points", []),
                "confidence": "rendah",
                "citations": citations,
                "debug": {
                    "best_score": best_score,
                    "mode": "fallback_natural_summary_after_retry",
                    "reason": "copypaste_detected_after_retry_or_parse_failed",
                    "raw_head": raw2[:500] if "raw2" in locals() else raw[:500],
                },
            }

        final_text = "\n\n".join([p for p in [greeting, answer, closing] if p]).strip()

        return {
            "abstain": False,
            "answer": final_text,
            "key_points": data.get("key_points", []),
            "confidence": data.get("confidence", "sedang"),
            "citations": citations,
            "debug": {"best_score": best_score, "mode": "llm_grounded_resume"},
        }

    finally:
        db.close()
