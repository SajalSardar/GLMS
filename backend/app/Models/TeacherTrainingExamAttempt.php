<?php

namespace App\Models;

use App\Support\TeacherTrainingExamGrading;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class TeacherTrainingExamAttempt extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'status' => 'in_progress',
    ];

    protected $fillable = [
        'teacher_training_exam_id', 'teacher_user_id', 'attempt_number', 'status',
        'started_at', 'submitted_at', 'score', 'total_possible_marks', 'passed',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'passed' => 'boolean',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExam::class, 'teacher_training_exam_id')->withTrashed();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }

    public function attemptQuestions(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamAttemptQuestion::class, 'teacher_training_exam_attempt_id')->orderBy('order_index');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamAttemptAnswer::class, 'teacher_training_exam_attempt_id');
    }

    public function finalizeIfExpired(): bool
    {
        if ($this->status !== 'in_progress') {
            return false;
        }

        $exam = $this->exam;

        if (! $exam->time_limit_minutes) {
            return false;
        }

        $deadline = $this->started_at->copy()->addMinutes($exam->time_limit_minutes);

        if (now()->lessThan($deadline)) {
            return false;
        }

        $this->finalize($deadline);

        return true;
    }

    public function finalize(?Carbon $at = null): void
    {
        $this->loadMissing(['attemptQuestions.question.options', 'answers']);

        DB::transaction(function () use ($at) {
            $score = 0;
            $total = 0;

            foreach ($this->attemptQuestions as $attemptQuestion) {
                $total += $attemptQuestion->marks;

                $answer = $this->answers->firstWhere('teacher_training_exam_question_id', $attemptQuestion->teacher_training_exam_question_id);
                $isCorrect = $answer !== null && TeacherTrainingExamGrading::isCorrect($attemptQuestion->question, $answer->selected_option_ids ?? []);
                $marksAwarded = $isCorrect ? $attemptQuestion->marks : 0;

                if ($answer !== null) {
                    $answer->update(['is_correct' => $isCorrect, 'marks_awarded' => $marksAwarded]);
                } else {
                    TeacherTrainingExamAttemptAnswer::create([
                        'teacher_training_exam_attempt_id' => $this->id,
                        'teacher_training_exam_question_id' => $attemptQuestion->teacher_training_exam_question_id,
                        'selected_option_ids' => [],
                        'is_correct' => false,
                        'marks_awarded' => 0,
                    ]);
                }

                $score += $marksAwarded;
            }

            $passed = $total > 0
                ? (($score / $total) * 100) >= $this->exam->pass_mark_percent
                : null;

            $this->update([
                'status' => 'submitted',
                'submitted_at' => $at ?? now(),
                'score' => $score,
                'total_possible_marks' => $total,
                'passed' => $passed,
            ]);
        });
    }
}
