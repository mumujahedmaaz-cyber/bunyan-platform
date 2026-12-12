<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramRun extends Model
{
    protected $table = 'program_runs';

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'program_id',
        'program_type',
        'run_code',
        'cohort_title',
        'participant_requirements',
        'time_commitment',
        'status',
        'instructor_or_lead_name',
        'registration_starts_at',
        'registration_ends_at',
        'starts_at',
        'ends_at',
        'timezone_name',
        'study_day_cutoff_hour',
        'capacity_limit',
        'active_form_version_id',
        'email_templates_json',
        'live_meeting_url',
        'recorded_video_url',
        'telegram_channel_post_url',
        'telegram_group_id',
        'google_drive_folder_id',
        'page_views_total',
        'form_starts_total',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_id' => 'integer',
            'registration_starts_at' => 'immutable_datetime',
            'registration_ends_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'study_day_cutoff_hour' => 'integer',
            'capacity_limit' => 'integer',
            'active_form_version_id' => 'integer',
            'email_templates_json' => 'array',
            'telegram_group_id' => 'integer',
            'page_views_total' => 'integer',
            'form_starts_total' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function scopePublicWorkshopRecordings(Builder $query): Builder
    {
        return $query->where('program_type', 'workshop')
            ->where('status', 'completed')
            ->whereHas('program', fn (Builder $programs) => $programs->where('is_published_on_catalog', true))
            ->where(function (Builder $recordings): void {
                $recordings->whereLike('recorded_video_url', 'https://%')
                    ->orWhereLike('recorded_video_url', 'http://%');
            })
            ->with('program')
            ->orderByDesc('ends_at')
            ->orderByDesc('id');
    }

    public function registrationIsOpen(): bool
    {
        return $this->status === 'registration_open'
            && ($this->registration_starts_at === null || $this->registration_starts_at->lte(now()))
            && ($this->registration_ends_at === null || $this->registration_ends_at->gte(now()));
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function activeFormVersion(): BelongsTo
    {
        return $this->belongsTo(ProgramFormVersion::class, 'active_form_version_id');
    }

    public function formVersions(): HasMany
    {
        return $this->hasMany(ProgramFormVersion::class, 'program_run_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'program_run_id');
    }

    public function drafts(): HasMany
    {
        return $this->hasMany(ApplicationDraft::class, 'program_run_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(BootcampStage::class, 'program_run_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(BootcampEnrollment::class, 'program_run_id');
    }

    public function pointsLedgers(): HasMany
    {
        return $this->hasMany(PointsLedger::class, 'program_run_id');
    }

    public function dailyLogs(): HasMany
    {
        return $this->hasMany(DailyLog::class, 'program_run_id');
    }

    public function shieldLogs(): HasMany
    {
        return $this->hasMany(EnrollmentShieldLog::class, 'program_run_id');
    }

    public function buddyPairs(): HasMany
    {
        return $this->hasMany(BuddyPair::class, 'program_run_id');
    }

    public function knowledgeBaseItems(): HasMany
    {
        return $this->hasMany(KnowledgeBaseItem::class, 'program_run_id');
    }
}
