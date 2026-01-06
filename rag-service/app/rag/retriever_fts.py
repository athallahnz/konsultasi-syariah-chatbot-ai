from sqlalchemy import text

def retrieve_top_docs_fts(db, query: str, top_k: int = 5):
    sql = text("""
        SELECT
            source_id, question, answer, ustadz, category, tags, url, content,
            ts_rank(to_tsvector('simple', coalesce(content,'')), plainto_tsquery('simple', :q)) AS rank
        FROM qa_documents
        WHERE to_tsvector('simple', coalesce(content,'')) @@ plainto_tsquery('simple', :q)
        ORDER BY rank DESC
        LIMIT :k
    """)
    rows = db.execute(sql, {"q": query, "k": int(top_k)}).mappings().all()
    return [dict(r) for r in rows]
