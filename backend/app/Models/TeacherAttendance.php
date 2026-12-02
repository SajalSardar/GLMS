<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherAttendance extends Model
{
    use Auditable, SoftDeletes, TenantScoped;

    public const STATUSES = ['present', 'absent', 'leave'];

    protected $fillable = [
        'teacher_profile_id',
        'school_id',
        'district_id',
        'date',
        'status',
        'check_in_at',
        'check_out_at',
        'corrected_by_id',
        'correction_note',
    ];

    protected function casts(): array
    {
        return [
            // Explicit Y-m-d format, not the bare 'date' cast: Eloquent's
            // write path for a bare 'date' cast still serializes through
            // the connection grammar's full datetime format ('Y-m-d
            // H:i:s'), so a bare cast stores e.g. "2026-11-30 00:00:00"
            // despite the column being a DATE column. That value sorts
            // lexicographically AFTER the date-only string "2026-11-30",
            // so report()'s/mine()'s whereBetween('date', [...->toDateString()])
            // upper-bound check silently excludes a row dated on the last
            // day of the queried range (same bug, same fix, as Attendance).
            // Forcing the Y-m-d format makes Eloquent write (and the DB
            // store) a plain date string matching every date-only
            // comparison already used against this column elsewhere.
            'date' => 'date:Y-m-d',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
        ];
    }

    public function teacherProfile(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_id');
    }
}
