<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\EncryptedJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends Model
{
    protected $table = 'notification_deliveries';

    protected $hidden = ['provider_request_json'];

    // Pass validated, authorized values, never an unfiltered HTTP request.
    protected $fillable = [
        'idempotency_key',
        'outbox_event_id',
        'student_id',
        'application_id',
        'draft_id',
        'channel',
        'recipient_address',
        'message_type',
        'status',
        'provider_name',
        'provider_message_id',
        'attempts_count',
        'last_attempt_at',
        'provider_accepted_at',
        'delivered_at',
        'last_error',
        'provider_request_json',
        'provider_first_attempt_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'outbox_event_id' => 'integer',
            'student_id' => 'integer',
            'application_id' => 'integer',
            'draft_id' => 'integer',
            'attempts_count' => 'integer',
            'last_attempt_at' => 'immutable_datetime',
            'provider_first_attempt_at' => 'immutable_datetime',
            'provider_request_json' => EncryptedJson::class,
            'provider_accepted_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function outboxEvent(): BelongsTo
    {
        return $this->belongsTo(AutomationOutbox::class, 'outbox_event_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(ApplicationDraft::class, 'draft_id');
    }
}
