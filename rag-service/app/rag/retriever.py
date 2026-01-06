from sqlalchemy import text

def _to_pgvector_literal(vec: list[float]) -> str:
    return "[" + ",".join(f"{x:.8f}" for x in vec) + "]"

def retrieve_top_chunks(db, qemb: list[float], top_k: int = 10):
    qemb_vec = _to_pgvector_literal(qemb)

    sql = text("""
        SELECT
            d.source_id,
            d.question,
            d.answer,
            d.ustadz,
            d.category,
            d.tags,
            d.url,
            c.chunk_text,
            (c.embedding <=> CAST(:qemb AS vector)) AS distance
        FROM qa_chunks c
        JOIN qa_documents d ON d.id = c.document_id
        ORDER BY c.embedding <=> CAST(:qemb AS vector)
        LIMIT :k
    """)

    return db.execute(sql, {"qemb": qemb_vec, "k": int(top_k)}).mappings().all()
