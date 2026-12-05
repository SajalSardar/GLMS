<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Question text can now embed inline images (data-URL-free — stored
     * as <img> tags pointing at uploaded files, but the HTML still carries
     * a <table> markup overhead on top of that) via the question bank's
     * rich text editor. A plain TEXT column tops out at 65,535 bytes,
     * which a table-heavy question could realistically exceed; longText
     * removes that ceiling, matching question_paper_items' own
     * question_text column (2026_11_27_143843_...).
     */
    public function up(): void
    {
        Schema::table('academic_questions', function (Blueprint $table) {
            $table->longText('question_text')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('academic_questions', function (Blueprint $table) {
            $table->text('question_text')->change();
        });
    }
};
