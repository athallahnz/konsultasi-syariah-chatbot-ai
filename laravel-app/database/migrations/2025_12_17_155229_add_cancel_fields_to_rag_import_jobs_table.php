<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rag_import_jobs', function (Blueprint $table) {
            $table->boolean('cancel_requested')->default(false)->after('mode');
        });
    }

    public function down(): void
    {
        Schema::table('rag_import_jobs', function (Blueprint $table) {
            $table->dropColumn('cancel_requested');
        });
    }
};
