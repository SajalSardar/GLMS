<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const BANGLA_DIGITS = [
        '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪',
        '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯',
    ];

    /**
     * One-off backfill requested for subject_id = 4 (Science): every
     * existing academic_questions.marks value for that subject is
     * converted from plain Western digits to Bangla numerals, now that
     * the column stores free text (see the preceding
     * 2026_12_11_160000_change_academic_questions_marks_to_string).
     */
    public function up(): void
    {
        DB::table('academic_questions')
            ->where('subject_id', 4)
            ->orderBy('id')
            ->each(function (object $row) {
                DB::table('academic_questions')
                    ->where('id', $row->id)
                    ->update(['marks' => strtr($row->marks, self::BANGLA_DIGITS)]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('academic_questions')
            ->where('subject_id', 4)
            ->orderBy('id')
            ->each(function (object $row) {
                DB::table('academic_questions')
                    ->where('id', $row->id)
                    ->update(['marks' => strtr($row->marks, array_flip(self::BANGLA_DIGITS))]);
            });
    }
};
