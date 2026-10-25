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

    public function statusLabel(): string
    {
        return match ($this->status) {
            'queued' => 'في طابور الإرسال',
            'sending' => 'جارٍ الإرسال',
            'accepted_by_provider', 'sent' => 'قبله مزود البريد — الوصول غير مؤكد',
            'delivered' => 'تم تأكيد الوصول',
            'failed_retryable' => 'تعثر مؤقت — ستتم إعادة المحاولة تلقائياً',
            'failed_permanent' => 'فشل الإرسال — يلزم تدخل المسؤول',
            'ambiguous_needs_review' => 'نتيجة الإرسال غير مؤكدة',
            'bounced' => 'ارتد البريد',
            default => 'حالة غير معروفة — راجع المسؤول',
        };
    }

    public function failureGuidance(): ?string
    {
        if ($this->last_error === null) {
            return null;
        }

        return match ($this->last_error) {
            'email_provider_bounced' => 'ارتد البريد لدى المزود. تحقق من عنوان المستلم قبل أي إرسال جديد.',
            'email_provider_delivery_failed' => 'قبل المزود الرسالة ثم تعذر تسليمها. راجع سجل الرسالة في Resend.',
            'email_delivery_status_unavailable' => 'تعذر جلب تأكيد الوصول. تحقق من صلاحية قراءة الرسائل في Resend؛ لن يُعاد إرسال البريد.',
            'email_manual_review_required', 'email_provider_outcome_unknown' => 'تحقق من سجل Resend قبل أي إعادة إرسال لتجنب التكرار. قد تستمر المحاولات الآمنة تلقائياً ضمن مهلة منع التكرار.',
            'email_provider_request_rejected' => 'راجع صلاحيات Resend وعنوان المرسل وحدود الإرسال. لا تنشئ إشعاراً مكرراً.',
            'email_decision_superseded' => 'تغير القرار أو لم تُؤكد المقابلة؛ لم يُرسل القرار القديم.',
            'email_retry_window_expired', 'email_retry_limit_exhausted' => 'انتهت محاولات الإرسال الآمنة. راجع سجل المزود قبل إعادة الإرسال.',
            'email_action_link_missing', 'email_action_link_expired' => 'رابط القبول غير متاح أو انتهت صلاحيته. راجع مواعيد الدفعة ورابط الدخول.',
            default => 'تعذر إرسال الإشعار. اطلب من المسؤول مراجعة سجل الإرسال باستخدام رقم الإشعار.',
        };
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
