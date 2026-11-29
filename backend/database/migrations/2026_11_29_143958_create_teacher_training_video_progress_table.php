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
        Schema::create('teacher_training_video_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_video_id')->constrained('teacher_training_videos', indexName: 'tt_video_progress_video_foreign')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->string('status')->default('not_started');
            $table->unsignedInteger('max_position_seconds')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['teacher_training_video_id', 'teacher_user_id'], 'tt_video_progress_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_training_video_progress');
    }
};
