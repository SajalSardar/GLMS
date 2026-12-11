<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Same reasoning as 2026_12_11_140000_change_question_papers_time_and_marks_to_string
     * and 2026_12_11_150000_change_question_paper_items_marks_to_string: a
     * question's marks value is kept exactly as typed — Bangla numerals
     * included — rather than parsed into an integer.
     */
    public function up(): void
    {
        Schema::table('academic_questions', function (Blueprint $table) {
            $table->string('marks', 10)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Lossy if any stored value isn't a plain Western-numeral integer —
     * same tradeoff the sibling migrations' own down() accepts.
     */
    public function down(): void
    {
        Schema::table('academic_questions', function (Blueprint $table) {
            $table->unsignedInteger('marks')->change();
        });
    }
};
