<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BootcampEnrollment extends Model
{
    protected $table = 'bootcamp_enrollments';

    protected $fillable = [
        'program_run_id',
        'application_id',
        'current_stage_id',
        'academic_status',
        'leave_status',
        'shield_or_leave_until_date',
        'shields_remaining_in_stage',
        'cached_total_points',
        'current_streak_days',
        'longest_streak_days',
        'last_counted_study_date',
        'assigned_mentor_id',
        'graduated_at',
        'eliminated_at',
        'withdrawn_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'application_id' => 'integer',
            'current_stage_id' => 'integer',
            'shield_or_leave_until_date' => 'immutable_date',
            'shields_remaining_in_stage' => 'integer',
            'cached_total_points' => 'integer',
            'current_streak_days' => 'integer',
            'longest_streak_days' => 'integer',
            'last_counted_study_date' => 'immutable_date',
            'assigned_mentor_id' => 'integer',
            'graduated_at' => 'immutable_datetime',
            'eliminated_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(BootcampStage::class, 'current_stage_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_mentor_id');
    }

    public function stageProgresses(): HasMany
    {
        return $this->hasMany(EnrollmentStageProgress::class, 'enrollment_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class, 'enrollment_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(TaskSubmission::class, 'enrollment_id');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class, 'enrollment_id');
    }

    public function pointsLedgers(): HasMany
    {
        return $this->hasMany(PointsLedger::class, 'enrollment_id');
    }

    public function dailyLogs(): HasMany
    {
        return $this->hasMany(DailyLog::class, 'enrollment_id');
    }

    public function shieldLogs(): HasMany
    {
        return $this->hasMany(EnrollmentShieldLog::class, 'enrollment_id');
    }

    public function activeBuddyMembership(): HasOne
    {
        return $this->hasOne(ActiveBuddyMembership::class, 'enrollment_id');
    }

    public function buddyPairsLow(): HasMany
    {
        return $this->hasMany(BuddyPair::class, 'enrollment_low_id');
    }

    public function buddyPairsHigh(): HasMany
    {
        return $this->hasMany(BuddyPair::class, 'enrollment_high_id');
    }
}
