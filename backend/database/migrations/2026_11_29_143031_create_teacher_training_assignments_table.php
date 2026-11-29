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
        Schema::create('teacher_training_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamps();

            $table->unique(['teacher_training_course_id', 'teacher_user_id'], 'tt_assignment_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_training_assignments');
    }
};
