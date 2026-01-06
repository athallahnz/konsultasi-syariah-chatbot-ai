<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        Schema::create('qa_chunks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('document_id');
            $table->integer('chunk_order')->default(0);
            $table->longText('chunk_text');
            $table->jsonb('meta')->nullable();
            $table->timestamps();

            $table->foreign('document_id')->references('id')->on('qa_documents')->onDelete('cascade');
            $table->index(['document_id', 'chunk_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_chunks');
    }
};
