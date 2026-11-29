<?php

namespace App\Models;

use App\Models\Concerns\TenantScoped;
use App\Services\TeacherTrainingEnrollmentService;
use Database\Factories\TeacherUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'bn_name', 'email', 'phone', 'password', 'role_id', 'school_id', 'district_id'])]
#[Hidden(['password', 'remember_token'])]
class TeacherUser extends Authenticatable
{
    /** @use HasFactory<TeacherUserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, TenantScoped;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class, 'user_id');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->role?->loadMissing('permissions')->hasPermission($permission) ?? false;
    }

    protected static function booted(): void
    {
        static::created(function (TeacherUser $teacher) {
            app(TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher);
        });
    }
}
