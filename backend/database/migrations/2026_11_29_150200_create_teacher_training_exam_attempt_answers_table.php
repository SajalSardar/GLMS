<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exam_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts', indexName: 'tt_attempt_answer_attempt_foreign')->cascadeOnDelete();
            $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions', indexName: 'tt_attempt_answer_question_foreign')->cascadeOnDelete();
            $table->json('selected_option_ids')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->unsignedSmallInteger('marks_awarded')->nullable();
            $table->timestamps();

            $table->unique(['teacher_training_exam_attempt_id', 'teacher_training_exam_question_id'], 'tt_attempt_answer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_attempt_answers');
    }
};
