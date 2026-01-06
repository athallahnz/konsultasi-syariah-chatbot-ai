import json
import requests
from ..settings import settings

def generate_answer(system_prompt: str, user_prompt: str) -> str:
    prompt = f"{system_prompt}\n\n{user_prompt}"

    payload = {
        "model": settings.OLLAMA_CHAT_MODEL,
        "prompt": prompt,
        "stream": False,
        # Stop tokens: memaksa berhenti setelah JSON
        # (umumnya model akan selesai di "}\n", ini membantu menghindari tambahan teks)
        "stop": ["\n\n", "\n```", "```", "\n\nSumber:", "\n\nRujukan:"],
        "options": {
            # Lebih deterministik
            "temperature": 0.15,
            "top_p": 0.9,
            # Menekan pengulangan / copy-paste
            "repeat_penalty": 1.18,
            # Batasi panjang keluaran agar tidak melebar
            "num_predict": 420,
        },
    }

    r = requests.post(
        f"{settings.OLLAMA_BASE_URL}/api/generate",
        json=payload,
        timeout=180,
    )
    r.raise_for_status()

    out = (r.json().get("response", "") or "").strip()

    # Hard cleanup: jika model mengembalikan codefence/teks ekstra,
    # coba ambil blok JSON pertama.
    # Ini bukan pengganti prompt, tapi safety-net.
    if out.startswith("```"):
        out = out.strip("`").strip()

    # Ambil JSON pertama jika ada teks lain
    first_brace = out.find("{")
    last_brace = out.rfind("}")
    if first_brace != -1 and last_brace != -1 and last_brace > first_brace:
        candidate = out[first_brace:last_brace+1].strip()
        # validasi cepat
        try:
            json.loads(candidate)
            return candidate
        except Exception:
            pass

    return out
