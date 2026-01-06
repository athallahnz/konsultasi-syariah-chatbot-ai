def build_prompt(question: str, contexts: list[dict]) -> dict:
    contexts_for_answer = contexts[:2]

    ctx_blocks = []
    for i, c in enumerate(contexts_for_answer, start=1):
        ctx_blocks.append(
            f"[KONTEKS {i}]\n"
            f"question_ref: {c.get('question')}\n"
            f"isi:\n{c.get('chunk_text')}\n"
        )

    system = (
        "Anda adalah asisten konsultasi syariah berbasis rujukan.\n"
        "ATURAN WAJIB:\n"
        "1) Jawab HANYA pertanyaan pengguna.\n"
        "2) Gunakan HANYA informasi dari KONTEKS.\n"
        "3) Jangan mencampur topik.\n"
        "4) Jangan menulis bagian rujukan/tautan (backend yang menambah).\n"
        "5) Jika informasi kurang detail, tetap jawab semampunya berdasarkan konteks, tanpa berspekulasi.\n"
    )

    user = (
        f"PERTANYAAN:\n{question}\n\n"
        f"KONTEKS:\n{'\n'.join(ctx_blocks)}\n\n"
        "Tugas: tulis jawaban singkat dan fokus berdasarkan konteks.\n"
    )

    return {"system": system, "user": user}
