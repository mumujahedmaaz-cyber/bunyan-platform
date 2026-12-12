<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Certificate extends Model
{
    protected $table = 'certificates';

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'verification_code',
        'program_run_id',
        'student_id',
        'application_id',
        'enrollment_id',
        'certificate_type',
        'status',
        'recipient_name_on_certificate',
        'final_project_github_url',
        'is_project_url_public',
        'issued_by',
        'issued_at',
        'revoked_by',
        'revoked_at',
        'revocation_reason',
        'replaces_certificate_id',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'program_run_id' => 'integer',
            'student_id' => 'integer',
            'application_id' => 'integer',
            'enrollment_id' => 'integer',
            'active_cert_guard' => 'integer',
            'is_project_url_public' => 'boolean',
            'issued_by' => 'integer',
            'issued_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
            'revoked_at' => 'immutable_datetime',
            'replaces_certificate_id' => 'integer',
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

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function replacedCertificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class, 'replaces_certificate_id');
    }

    public function replacements(): HasMany
    {
        return $this->hasMany(Certificate::class, 'replaces_certificate_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_id');
    }
}
