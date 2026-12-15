<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('exam_questions', 'archived_at')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable();
            });
        }

        if (!Schema::hasTable('exam_bank_imports')) {
            Schema::create('exam_bank_imports', function (Blueprint $table) {
                $table->string('edition')->primary();
                $table->timestamp('imported_at');
            });
        }
    }

    public function down(): void
    {
        // Keep historical references and the import receipt.
    }
};
