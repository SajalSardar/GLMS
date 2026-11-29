<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_exam_id')->constrained('teacher_training_exams')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->string('status')->default('in_progress');
            $table->dateTime('started_at');
            $table->dateTime('submitted_at')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('total_possible_marks')->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['teacher_training_exam_id', 'teacher_user_id', 'attempt_number'], 'tt_exam_attempt_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_attempts');
    }
};
