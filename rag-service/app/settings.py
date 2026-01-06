import os
from pathlib import Path
from pydantic import BaseModel
from dotenv import load_dotenv, find_dotenv

# Pastikan dotenv mencari dari current working directory dulu
env_path = find_dotenv(usecwd=True)

# Fallback: kalau tidak ketemu, pakai path absolut berdasarkan lokasi file ini
if not env_path:
    BASE_DIR = Path(__file__).resolve().parent.parent  # rag-service/
    env_path = str(BASE_DIR / ".env")

load_dotenv(env_path, override=True)

class Settings(BaseModel):
    DATABASE_URL: str = os.getenv("DATABASE_URL", "").strip()
    OLLAMA_BASE_URL: str = os.getenv("OLLAMA_BASE_URL", "http://127.0.0.1:11434").strip()
    OLLAMA_EMBED_MODEL: str = os.getenv("OLLAMA_EMBED_MODEL", "embeddinggemma").strip()
    OLLAMA_CHAT_MODEL: str = os.getenv("OLLAMA_CHAT_MODEL", "qwen2.5:7b-instruct").strip()
    EMBEDDING_DIM: int = int(os.getenv("EMBEDDING_DIM", "768"))

settings = Settings()

if not settings.DATABASE_URL:
    raise RuntimeError(f"DATABASE_URL kosong. Pastikan env terbaca. env_path={env_path}")
