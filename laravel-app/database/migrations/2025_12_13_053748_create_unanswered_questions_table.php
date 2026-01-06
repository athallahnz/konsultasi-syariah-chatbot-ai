<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('unanswered_questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->string('session_id', 120)->index();
            $table->text('question');

            // Ringkas response (untuk admin audit)
            $table->boolean('abstain')->default(true);
            $table->string('reason', 120)->nullable();          // contoh: below_min_score, no_rows
            $table->decimal('best_score', 6, 4)->nullable();    // contoh: 0.2711

            $table->string('status', 30)->default('new')->index(); // new|reviewed|answered|ignored
            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unanswered_questions');
    }
};
