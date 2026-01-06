def make_document_content(row: dict) -> str:
    q = (row.get("question") or "").strip()
    a = (row.get("answer") or "").strip()
    ust = (row.get("ustadz") or "").strip()
    cat = (row.get("category") or "").strip()
    tags = (row.get("tags") or "").strip()

    return (
        f"[PERTANYAAN]\n{q}\n\n"
        f"[JAWABAN USTADZ: {ust}]\n{a}\n\n"
        f"[KATEGORI]\n{cat}\n\n"
        f"[TAG]\n{tags}\n"
    )

def chunk_text(text: str, max_chars: int = 2500, overlap: int = 200) -> list[str]:
    text = text.strip()
    if len(text) <= max_chars:
        return [text]

    chunks, start = [], 0
    while start < len(text):
        end = min(len(text), start + max_chars)
        chunks.append(text[start:end])
        if end == len(text):
            break
        start = max(0, end - overlap)
    return chunks
