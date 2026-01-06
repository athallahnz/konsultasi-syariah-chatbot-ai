import requests
from ..settings import settings

class OllamaEmbedder:
    def embed(self, text: str) -> list[float]:
        r = requests.post(
            f"{settings.OLLAMA_BASE_URL}/api/embed",
            json={"model": settings.OLLAMA_EMBED_MODEL, "input": text},
            timeout=60,
        )
        r.raise_for_status()
        return r.json()["embeddings"][0]
