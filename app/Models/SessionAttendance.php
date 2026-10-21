<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionAttendance extends Model
{
    protected $table = 'session_attendances';

    protected $fillable = [
        'program_run_id',
        'session_id',
        'enrollment_id',
        'meeting_link_opened_at',
        'status',
        'evidence_source',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'session_id' => 'integer',
            'enrollment_id' => 'integer',
            'meeting_link_opened_at' => 'immutable_datetime',
            'verified_by' => 'integer',
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(StageSession::class, 'session_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
