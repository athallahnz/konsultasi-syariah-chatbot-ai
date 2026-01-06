def build_resume_prompt(question: str, contexts: list[dict]) -> dict:
    def compact(s: str, n: int = 350) -> str:
        s = (s or "").strip()
        return s[:n]

    blocks = []
    for i, c in enumerate(contexts, start=1):
        blocks.append(
            f"[S{i}]\n"
            f"ustadz: {c.get('ustadz')}\n"
            f"kategori: {c.get('category')}\n"
            f"ringkas_sumber:\n{compact(c.get('answer'))}\n"
        )

    system = (
        "Anda adalah EDITOR ringkasan (bukan ustadz).\n"
        "Tugas Anda: menyusun ulang isi rujukan menjadi jawaban yang mudah dipahami.\n\n"
        "ATURAN KETAT (WAJIB):\n"
        "1) DILARANG menyalin atau mengutip kalimat dari sumber (no verbatim).\n"
        "2) DILARANG meniru gaya bahasa sumber.\n"
        "3) DILARANG menulis kata-kata berikut di output: 'Jawaban:', 'Rujukan:', 'Sumber:', '- Ustadz'.\n"
        "4) DILARANG menambah fakta/hukum/dalil baru di luar sumber.\n"
        "5) Jika tidak mampu parafrase tanpa menyalin: output abstain=true.\n"
        "6) Output HARUS JSON valid saja, tanpa teks tambahan.\n\n"
        "GAYA:\n"
        "- Bahasa Indonesia natural, sopan, modern.\n"
        "- Maks 5–7 kalimat inti.\n"
        "- Wajib ada salam pembuka & penutup singkat.\n"
    )

    user = (
        f"PERTANYAAN:\n{question}\n\n"
        "RUJUKAN (ringkas):\n"
        + "\n---\n".join(blocks)
        + "\n\n"
        "Kembalikan JSON persis seperti format ini:\n"
        "{\n"
        '  \"abstain\": false,\n'
        '  \"greeting\": \"Assalamu’alaikum warahmatullahi wabarakatuh.\",\n'
        '  \"answer\": \"Ringkasan isi rujukan dengan bahasa sendiri.\",\n'
        '  \"key_points\": [\"Poin 1\", \"Poin 2\"],\n'
        '  \"closing\": \"Semoga bermanfaat. Wassalamu’alaikum warahmatullahi wabarakatuh.\",\n'
        '  \"confidence\": \"rendah|sedang|tinggi\"\n'
        "}\n\n"
        "Jika tidak cukup, kembalikan:\n"
        '{ \"abstain\": true }\n'
    )

    return {"system": system, "user": user}
