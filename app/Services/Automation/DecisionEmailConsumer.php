<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Exceptions\EmailProviderException;
use App\Models\AccessToken;
use App\Models\Application;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use App\Services\Security\AccessTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DecisionEmailConsumer
{
    public const EVENT_TYPE = 'send_decision_email';

    public function __construct(
        private readonly TransactionalOutboxService $outbox,
        private readonly ResendEmailProvider $provider,
        private readonly AccessTokenService $tokens,
    ) {}

    public function consume(int $limit = 20): int
    {
        if (! config('services.resend.verification_consumer_enabled')) {
            return 0;
        }
        $origin = (string) config('app.url');
        if (! config('services.resend.key') || ! filter_var($origin, FILTER_VALIDATE_URL)
            || (app()->isProduction() && parse_url($origin, PHP_URL_SCHEME) !== 'https')) {
            throw new RuntimeException('Email consumer requires a provider key and a valid application URL.');
        }

        $processed = 0;
        $deadline = now()->addSeconds(45);
        $this->reconcileProviderOutcomes();
        $worker = 'decision-email:'.Str::uuid();
        while ($processed < min(100, max(1, $limit)) && now()->lt($deadline)) {
            $event = $this->outbox->claimBatch($worker, 1, 120, ['dispatch_decision_batch', self::EVENT_TYPE])->first();
            if ($event === null) {
                break;
            }
            if ($event->event_type === 'dispatch_decision_batch') {
                $this->expandBatch($event);
            } else {
                $this->process($event);
            }
            $processed++;
        }
        NotificationDelivery::whereHas('outboxEvent', fn ($query) => $query
            ->whereIn('event_type', [self::EVENT_TYPE, 'dispatch_decision_batch'])->where('status', 'failed_permanent'))
            ->whereIn('status', ['queued', 'failed_retryable'])
            ->update(['status' => 'failed_permanent', 'last_error' => 'email_retry_limit_exhausted']);
        NotificationDelivery::whereHas('outboxEvent', fn ($query) => $query
            ->whereIn('event_type', [self::EVENT_TYPE, 'dispatch_decision_batch'])->where('status', 'failed_permanent'))
            ->whereIn('status', ['sending', 'ambiguous_needs_review'])
            ->update(['status' => 'ambiguous_needs_review', 'last_error' => 'email_manual_review_required']);

        return $processed;
    }

    private function reconcileProviderOutcomes(): void
    {
        $deliveries = NotificationDelivery::where('status', 'accepted_by_provider')
            ->where('provider_name', 'resend')->whereNotNull('provider_message_id')
            ->whereIn('message_type', ['decision_accepted', 'decision_rejected', 'decision_waitlisted'])
            ->where('updated_at', '<=', now()->subMinutes(5))->orderBy('updated_at')->limit(2)->get();
        foreach ($deliveries as $delivery) {
            try {
                $status = $this->provider->deliveryStatus($delivery->provider_message_id);
                $error = match ($status) {
                    'bounced' => 'email_provider_bounced',
                    'failed_permanent' => 'email_provider_delivery_failed',
                    default => null,
                };
            } catch (EmailProviderException) {
                $status = null;
                $error = 'email_delivery_status_unavailable';
            }
            NotificationDelivery::whereKey($delivery->id)->where('status', 'accepted_by_provider')
                ->where('provider_message_id', $delivery->provider_message_id)->update([
                    'status' => $status ?? 'accepted_by_provider',
                    'delivered_at' => $status === 'delivered' ? now() : null,
                    'last_error' => $error,
                    'updated_at' => now(),
                ]);
        }
    }

    private function expandBatch(AutomationOutbox $claimed): void
    {
        DB::transaction(function () use ($claimed): void {
            $event = $this->ownedEvent($claimed);
            if ($event === null) {
                return;
            }
            $deliveries = NotificationDelivery::where('outbox_event_id', $event->id)->lockForUpdate()->get();
            foreach ($deliveries as $delivery) {
                $child = $this->outbox->enqueueEvent(self::EVENT_TYPE, 'application', $delivery->application_id, [
                    'action_link' => $event->payload_json['action_links'][$delivery->application_id] ?? null,
                ]);
                $delivery->update(['outbox_event_id' => $child->id]);
            }
            $this->outbox->completeEvent($event->id, $event->lease_token);
        });
    }

    public function process(AutomationOutbox $claimed): void
    {
        if (! config('services.resend.verification_consumer_enabled')) {
            return;
        }
        $prepared = DB::transaction(function () use ($claimed): ?array {
            $event = $this->ownedEvent($claimed);
            if ($event === null || $event->event_type !== self::EVENT_TYPE) {
                return null;
            }
            $deliveries = NotificationDelivery::where('outbox_event_id', $event->id)->lockForUpdate()->get();
            if ($deliveries->count() !== 1) {
                $this->stop($event, null, 'email_delivery_tracking_invalid');

                return null;
            }
            $delivery = $deliveries->first();
            if (in_array($delivery->status, ['accepted_by_provider', 'delivered'], true)) {
                $this->outbox->completeEvent($event->id, $event->lease_token);

                return null;
            }
            if (in_array($delivery->status, ['failed_permanent', 'bounced'], true)
                || $delivery->last_error === 'email_manual_review_required') {
                $this->stop($event, null, 'email_delivery_already_terminal');

                return null;
            }
            $uncertain = in_array($delivery->status, ['sending', 'ambiguous_needs_review'], true);
            if (($uncertain || $delivery->attempts_count > 0)
                && ($delivery->provider_request_json === null || $delivery->provider_first_attempt_at === null)) {
                $this->stop($event, $delivery, 'email_manual_review_required', true);

                return null;
            }
            if ($delivery->provider_first_attempt_at?->addHours(23)->lte(now()->addSeconds(25))) {
                $this->stop($event, $delivery, $uncertain ? 'email_manual_review_required' : 'email_retry_window_expired', $uncertain);

                return null;
            }
            $application = Application::with('programRun')->find($delivery->application_id);
            if ($application === null || $event->aggregate_type !== 'application' || $event->aggregate_id !== $application->id
                || $delivery->channel !== 'email' || ! in_array($delivery->message_type, ['decision_accepted', 'decision_rejected', 'decision_waitlisted'], true)
                || ! filter_var($delivery->recipient_address, FILTER_VALIDATE_EMAIL) || $delivery->idempotency_key === '') {
                $this->stop($event, $delivery, 'email_delivery_tracking_invalid', $uncertain);

                return null;
            }
            if ($delivery->message_type !== 'decision_'.$application->status
                || ($application->programRun->program_type === 'bootcamp' && $application->status === 'accepted' && ! $application->interview_confirmed)) {
                $this->stop($event, $delivery, $uncertain ? 'email_manual_review_required' : 'email_decision_superseded', $uncertain);

                return null;
            }
            if ($delivery->provider_request_json === null) {
                $decision = match ($application->status) {
                    'accepted' => 'يسعدنا إبلاغك بقبول طلبك.',
                    'rejected' => 'نعتذر عن عدم قبول طلبك في هذه الدفعة. نشكرك على اهتمامك ونتمنى لك التوفيق في الفرص القادمة.',
                    'waitlisted' => 'تم إدراج طلبك في قائمة الانتظار. سنبلغك عند توفر مقعد.',
                };
                $action = $event->payload_json['action_link'] ?? null;
                $url = null;
                $onboardingToken = null;
                $expiresAt = null;
                if ($application->status === 'accepted') {
                    if (! is_array($action) || ! is_string($action['token'] ?? null)) {
                        $this->stop($event, $delivery, 'email_action_link_missing');

                        return null;
                    }
                    $isWorkshop = $application->programRun->program_type === 'workshop';
                    $purpose = $isWorkshop ? 'workshop_meeting_entry' : 'telegram_link_onboarding';
                    $token = AccessToken::where('token_hash', hash('sha256', $action['token']))
                        ->where('purpose', $purpose)->where('application_id', $application->id)->lockForUpdate()->first();
                    if ($token === null || $token->revoked_at !== null || ($token->max_uses !== null && $token->uses_count >= $token->max_uses)) {
                        $this->stop($event, $delivery, 'email_action_link_missing');

                        return null;
                    }
                    if (! $token->expires_at->isFuture()) {
                        $expiration = $isWorkshop ? ($application->programRun->ends_at ?? now()->addDays(7)) : now()->addHours(48);
                        if (! $expiration->isFuture()) {
                            $this->stop($event, $delivery, 'email_action_link_expired');

                            return null;
                        }
                        $replacement = $this->tokens->issueToken($purpose, $expiration, studentId: $application->student_id, applicationId: $application->id);
                        $action['token'] = $replacement['plain_token'];
                        $token = $replacement['model'];
                        $event->update(['payload_json' => array_replace($event->payload_json, ['action_link' => $action])]);
                    }
                    $expiresAt = $token->expires_at->utc()->format('Y-m-d H:i').' UTC';
                    if ($isWorkshop) {
                        $url = rtrim((string) config('app.url'), '/').route('public.workshops.attend', ['token' => $action['token']], absolute: false);
                    } else {
                        $onboardingToken = $action['token'];
                        $botUsername = (string) config('services.telegram.bot_username');
                        if (preg_match('/\A[A-Za-z0-9_]{5,32}\z/', $botUsername)) {
                            $url = 'https://t.me/'.$botUsername.'?start='.$onboardingToken;
                        }
                    }
                }
                $title = $application->programRun->cohort_title;
                $text = "بُنيان\n{$title}\n{$decision}".($url ? "\nرابط متابعة القبول: {$url}" : '');
                if ($onboardingToken !== null) {
                    $text .= "\nرمز ربط حسابك بتيليجرام عبر بوت سداد: {$onboardingToken}\nاحتفظ به لاستخدامه في خطوة الربط، ولا تشاركه مع الآخرين.";
                }
                if ($expiresAt !== null) {
                    $text .= "\nتنتهي صلاحية الرابط أو الرمز في {$expiresAt}.";
                }
                $delivery->provider_request_json = [
                    'from' => 'Bunyan <notifications@mail.bunyanteam.tech>',
                    'to' => [$delivery->recipient_address],
                    'subject' => 'نتيجة طلبك | '.$title,
                    'text' => $text,
                    'html' => view('emails.admission-decision', compact('title', 'decision', 'url', 'onboardingToken', 'expiresAt'))->render(),
                ];
            }
            $delivery->provider_first_attempt_at ??= now();
            $delivery->status = 'sending';
            $delivery->provider_name = 'resend';
            $delivery->attempts_count++;
            $delivery->last_attempt_at = now();
            $delivery->save();

            return ['id' => $delivery->id, 'request' => $delivery->provider_request_json, 'key' => $delivery->idempotency_key, 'uncertain' => $uncertain];
        });
        if ($prepared === null) {
            return;
        }
        $canSend = DB::transaction(function () use ($claimed): bool {
            return $this->ownedEvent($claimed)?->lease_expires_at->gt(now()->addSeconds(25)) ?? false;
        });
        if (! $canSend) {
            return;
        }
        try {
            $messageId = $this->provider->send($prepared['request'], $prepared['key']);
            $failure = null;
        } catch (EmailProviderException $exception) {
            $messageId = null;
            $failure = $exception;
        }
        DB::transaction(function () use ($claimed, $prepared, $messageId, $failure): void {
            $event = $this->ownedEvent($claimed);
            if ($event === null) {
                return;
            }
            $delivery = NotificationDelivery::whereKey($prepared['id'])->lockForUpdate()->firstOrFail();
            if ($failure === null) {
                $delivery->update(['status' => 'accepted_by_provider', 'provider_message_id' => $messageId, 'provider_accepted_at' => now(), 'last_error' => null]);
                $this->outbox->completeEvent($event->id, $event->lease_token);

                return;
            }
            $ambiguous = $failure->ambiguous || $prepared['uncertain'];
            if (! $failure->retryable || $event->attempts >= $event->max_attempts) {
                $this->stop($event, $delivery, $ambiguous ? 'email_manual_review_required' : $failure->getMessage(), $ambiguous);

                return;
            }
            $delivery->update(['status' => $ambiguous ? 'ambiguous_needs_review' : 'failed_retryable', 'last_error' => $failure->getMessage()]);
            $this->outbox->failEvent($event->id, $event->lease_token, $failure->getMessage());
        });
    }

    private function ownedEvent(AutomationOutbox $claimed): ?AutomationOutbox
    {
        return AutomationOutbox::whereKey($claimed->id)->whereIn('event_type', ['dispatch_decision_batch', self::EVENT_TYPE])
            ->where('status', 'processing')->where('lease_token', $claimed->lease_token)->whereNotNull('lease_token')
            ->where('lease_expires_at', '>', now())->lockForUpdate()->first();
    }

    private function stop(AutomationOutbox $event, ?NotificationDelivery $delivery, string $reason, bool $ambiguous = false): void
    {
        $delivery?->update(['status' => $ambiguous ? 'ambiguous_needs_review' : 'failed_permanent', 'last_error' => $reason]);
        $event->update(['status' => 'failed_permanent', 'last_error' => $reason, 'lease_token' => null, 'lease_expires_at' => null]);
    }
}
