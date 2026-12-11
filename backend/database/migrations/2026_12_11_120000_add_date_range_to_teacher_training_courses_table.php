<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The window a course is meant to be taken within — both nullable so
     * an existing course (or a new one left open-ended) keeps working
     * unchanged. Purely informational: nothing in the app currently
     * blocks watching videos or taking the exam once `to_date` has
     * passed, same as `published_at` never gated anything on its own.
     */
    public function up(): void
    {
        Schema::table('teacher_training_courses', function (Blueprint $table) {
            $table->date('from_date')->nullable()->after('status');
            $table->date('to_date')->nullable()->after('from_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('teacher_training_courses', function (Blueprint $table) {
            $table->dropColumn(['from_date', 'to_date']);
        });
    }
};
