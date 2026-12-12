<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessToken extends Model
{
    protected $table = 'access_tokens';

    public const UPDATED_AT = null;

    protected $hidden = ['token_hash'];

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'token_hash',
        'purpose',
        'draft_id',
        'student_id',
        'application_id',
        'max_uses',
        'uses_count',
        'expires_at',
        'first_used_at',
        'last_used_at',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'draft_id' => 'integer',
            'student_id' => 'integer',
            'application_id' => 'integer',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'expires_at' => 'immutable_datetime',
            'first_used_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(ApplicationDraft::class, 'draft_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
