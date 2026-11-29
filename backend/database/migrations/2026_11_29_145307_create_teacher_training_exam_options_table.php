<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exam_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions', indexName: 'tt_exam_option_question_foreign')->cascadeOnDelete();
            $table->string('option_text');
            $table->string('bn_option_text')->nullable();
            $table->boolean('is_correct')->default(false);
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_options');
    }
};
