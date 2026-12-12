<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Application extends Model
{
    protected $table = 'applications';

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'program_run_id',
        'student_id',
        'form_version_id',
        'applicant_snapshot_json',
        'answers_json',
        'email_verified_at',
        'status',
        'interview_confirmed',
        'reviewed_by',
        'reviewed_at',
        'decision_reason',
        'traffic_source',
        'meeting_link_opened_at',
        'meeting_link_open_count',
        'attendance_status',
        'attendance_evidence_source',
        'attendance_confirmed_by',
        'attendance_confirmed_at',
        'joined_telegram_group_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'student_id' => 'integer',
            'form_version_id' => 'integer',
            'applicant_snapshot_json' => 'array',
            'answers_json' => 'array',
            'email_verified_at' => 'immutable_datetime',
            'interview_confirmed' => 'boolean',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'meeting_link_opened_at' => 'immutable_datetime',
            'meeting_link_open_count' => 'integer',
            'attendance_confirmed_by' => 'integer',
            'attendance_confirmed_at' => 'immutable_datetime',
            'joined_telegram_group_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(ProgramFormVersion::class, 'form_version_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function attendanceConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attendance_confirmed_by');
    }

    public function convertedDrafts(): HasMany
    {
        return $this->hasMany(ApplicationDraft::class, 'converted_application_id');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class, 'application_id');
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(BootcampEnrollment::class, 'application_id');
    }
}
