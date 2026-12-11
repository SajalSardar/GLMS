<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Both columns now store whatever digit string the teacher typed —
     * Bangla numerals included — rather than a parsed integer, so a
     * value like "৭০" round-trips exactly as entered instead of being
     * silently normalized to "70". See QuestionBuilderPage.tsx's digit
     * input handling and StoreQuestionPaperRequest's updated regex rule.
     */
    public function up(): void
    {
        Schema::table('question_papers', function (Blueprint $table) {
            $table->string('time_duration_minutes', 10)->nullable()->change();
            $table->string('full_marks', 10)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Lossy if any stored value isn't a plain Western-numeral integer
     * (e.g. Bangla digits, or anything longer than an unsigned int can
     * hold) — same tradeoff every other column-narrowing down() in this
     * app accepts.
     */
    public function down(): void
    {
        Schema::table('question_papers', function (Blueprint $table) {
            $table->unsignedInteger('time_duration_minutes')->nullable()->change();
            $table->unsignedInteger('full_marks')->nullable()->change();
        });
    }
};
