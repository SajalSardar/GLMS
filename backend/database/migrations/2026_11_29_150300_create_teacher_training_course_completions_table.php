<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('teacher_training_course_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses', indexName: 'tt_course_completion_course_foreign')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts', indexName: 'tt_course_completion_attempt_foreign')->cascadeOnDelete();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['teacher_training_course_id', 'teacher_user_id'], 'tt_course_completion_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_training_course_completions');
    }
};
