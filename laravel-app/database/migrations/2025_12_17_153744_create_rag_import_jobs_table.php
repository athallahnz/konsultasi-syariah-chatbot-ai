<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rag_import_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('file_path');              // path file excel di storage
            $table->string('original_name')->nullable();
            $table->string('mode')->default('upsert'); // upsert|rebuild

            $table->string('status')->default('queued'); // queued|running|success|failed
            $table->unsignedTinyInteger('progress')->default(0); // 0-100
            $table->text('message')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rag_import_jobs');
    }
};
