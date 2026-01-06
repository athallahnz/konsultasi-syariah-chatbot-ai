<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE qa_chunks ADD COLUMN embedding vector(768)");
        DB::statement("CREATE INDEX qa_chunks_embedding_ivfflat ON qa_chunks USING ivfflat (embedding vector_cosine_ops) WITH (lists = 100)");
    }

    public function down(): void
    {
        DB::statement("DROP INDEX IF EXISTS qa_chunks_embedding_ivfflat");
        DB::statement("ALTER TABLE qa_chunks DROP COLUMN IF EXISTS embedding");
    }
};
