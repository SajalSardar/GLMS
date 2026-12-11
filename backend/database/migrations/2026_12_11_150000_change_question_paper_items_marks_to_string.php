<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Same reasoning as 2026_12_11_140000_change_question_papers_time_and_marks_to_string:
     * a per-question marks value is kept exactly as the teacher typed it —
     * Bangla numerals included — rather than parsed into an integer.
     */
    public function up(): void
    {
        Schema::table('question_paper_items', function (Blueprint $table) {
            $table->string('marks', 10)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Lossy if any stored value isn't a plain Western-numeral integer —
     * same tradeoff the sibling migration's own down() accepts.
     */
    public function down(): void
    {
        Schema::table('question_paper_items', function (Blueprint $table) {
            $table->unsignedInteger('marks')->nullable()->change();
        });
    }
};
