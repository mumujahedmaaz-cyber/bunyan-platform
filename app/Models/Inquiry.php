<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inquiry extends Model
{
    protected $table = 'inquiries';

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'email_normalized',
        'inquiry_type',
        'full_name',
        'email',
        'phone_or_telegram',
        'organization_name',
        'role_or_specialty',
        'weekly_availability_hours',
        'portfolio_or_linkedin_url',
        'message_or_proposal',
        'extra_payload_json',
        'status',
        'assigned_to',
        'internal_notes',
        'next_follow_up_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $inquiry): void {
            if (is_string($inquiry->email)) {
                $inquiry->email = trim($inquiry->email);
                $inquiry->email_normalized = mb_strtolower($inquiry->email);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'weekly_availability_hours' => 'integer',
            'extra_payload_json' => 'array',
            'assigned_to' => 'integer',
            'next_follow_up_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
