<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('qa_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('source_id')->unique(); // Excel: id
            $table->text('question');
            $table->longText('answer');
            $table->longText('content');
            $table->string('ustadz')->nullable();
            $table->string('category')->nullable();
            $table->text('tags')->nullable();
            $table->text('url')->nullable();
            $table->timestamps();

            $table->index('ustadz');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_documents');
    }
};
