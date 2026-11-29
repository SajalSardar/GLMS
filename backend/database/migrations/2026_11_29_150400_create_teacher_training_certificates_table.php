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
        Schema::create('teacher_training_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_course_completion_id')->unique('tt_certificate_completion_unique')->constrained('teacher_training_course_completions', indexName: 'tt_certificate_completion_foreign')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
            $table->string('certificate_number')->unique();
            $table->unsignedTinyInteger('score_percent');
            $table->timestamp('issued_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_training_certificates');
    }
};
