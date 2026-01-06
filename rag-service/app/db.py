import os
from sqlalchemy import create_engine
from sqlalchemy.orm import sessionmaker

DATABASE_URL = os.getenv("DATABASE_URL")
if not DATABASE_URL:
    raise RuntimeError("DATABASE_URL is not set")

# otomatis disable SSL untuk docker lokal jika tidak dispesifikkan
connect_args = {
    "connect_timeout": 10,
}

# hanya aktifkan SSL jika diminta eksplisit
if "sslmode=" not in DATABASE_URL:
    connect_args["sslmode"] = "disable"

engine = create_engine(
    DATABASE_URL,
    pool_pre_ping=True,
    pool_size=5,
    max_overflow=5,
    connect_args=connect_args,
)

SessionLocal = sessionmaker(autocommit=False, autoflush=False, bind=engine)
