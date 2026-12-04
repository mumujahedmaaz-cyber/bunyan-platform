<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Exceptions\EmailProviderException;
use App\Models\AccessToken;
use App\Models\ApplicationDraft;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class VerificationEmailConsumer
{
    public const EVENT_TYPE = 'send_verification_email';

    public function __construct(
        private readonly TransactionalOutboxService $outbox,
        private readonly ResendEmailProvider $provider,
    ) {}

    public function consume(int $limit = 20): int
    {
        if (! config('services.resend.verification_consumer_enabled')) {
            return 0;
        }
        $origin = (string) config('app.url');
        if (! filter_var($origin, FILTER_VALIDATE_URL)
            || (app()->isProduction() && parse_url($origin, PHP_URL_SCHEME) !== 'https')) {
            throw new RuntimeException('Email consumer requires a provider key and a valid application URL (HTTPS in production).');
        }

        $workerId = 'verification-email:'.Str::uuid();
        $processed = 0;
        $deadline = now()->addSeconds(45);
        for ($index = 0; $index < min(100, max(1, $limit)) && now()->lt($deadline); $index++) {
            $event = $this->outbox->claimBatch($workerId, limit: 1, leaseSeconds: 120, eventTypes: [self::EVENT_TYPE])->first();
            if ($event === null) {
                break;
            }
            $this->process($event);
            $processed++;
        }
        $this->reconcileExhaustedDeliveries();

        return $processed;
    }

    public function process(AutomationOutbox $claimed): void
    {
        if (! config('services.resend.verification_consumer_enabled')) {
            return;
        }

        $prepared = DB::transaction(function () use ($claimed): ?array {
            $event = $this->ownedEvent($claimed);
            if ($event === null) {
                return null;
            }
            $deliveries = NotificationDelivery::where('outbox_event_id', $event->id)->lockForUpdate()->get();
            if ($deliveries->count() !== 1) {
                $this->stop($event, null, 'email_delivery_tracking_invalid');

                return null;
            }
            $delivery = $deliveries->first();
            if ($delivery->channel !== 'email' || $delivery->message_type !== 'email_verification') {
                $this->stop($event, null, 'email_delivery_tracking_invalid');

                return null;
            }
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
            if (($uncertain || $delivery->attempts_count > 0 || $event->attempts > 1)
                && ($delivery->provider_first_attempt_at === null || $delivery->provider_request_json === null)) {
                $this->stop($event, $delivery, 'email_manual_review_required', true);

                return null;
            }
            if ($delivery->provider_first_attempt_at !== null && $delivery->provider_first_attempt_at->addHours(23)->lte(now())) {
                $this->stop($event, $delivery, $uncertain ? 'email_manual_review_required' : 'email_retry_window_expired', $uncertain);

                return null;
            }

            $payload = $event->payload_json;
            $plainToken = $payload['plain_token'] ?? null;
            $draft = ApplicationDraft::find($delivery->draft_id);
            $token = is_string($plainToken) && preg_match('/\A[0-9a-f]{64}\z/', $plainToken)
                ? AccessToken::where('token_hash', hash('sha256', $plainToken))
                    ->where('purpose', 'draft_email_verification')->where('draft_id', $delivery->draft_id)->first()
                : null;
            if (! $this->isActionable($draft, $token)) {
                $this->stop($event, $delivery, $uncertain ? 'email_manual_review_required' : 'email_verification_no_longer_actionable', $uncertain);

                return null;
            }
            if ($event->aggregate_type !== 'application_draft' || $event->aggregate_id !== $draft->id
                || ($payload['draft_id'] ?? null) !== $draft->id
                || ($payload['email'] ?? null) !== $delivery->recipient_address
                || $delivery->recipient_address !== $draft->submitted_email
                || ! filter_var($delivery->recipient_address, FILTER_VALIDATE_EMAIL)
                || $delivery->idempotency_key === '') {
                $this->stop($event, $delivery, $uncertain ? 'email_manual_review_required' : 'email_verification_payload_invalid', $uncertain);

                return null;
            }

            if ($delivery->provider_request_json === null) {
                $url = rtrim((string) config('app.url'), '/').route('public.applications.verify', ['token' => $plainToken], absolute: false);
                $expires = $draft->expires_at->min($token->expires_at)->utc()->format('Y-m-d H:i').' UTC';
                $delivery->provider_request_json = [
                    'from' => sprintf('%s <%s>', (string) config('mail.from.name', 'Bunyan'), (string) config('mail.from.address', 'hello@example.com')),
                    'to' => [$delivery->recipient_address],
                    'subject' => 'تأكيد بريدك الإلكتروني | بُنيان',
                    'html' => view('emails.verify-registration', ['verificationUrl' => $url, 'expiresAt' => $expires])->render(),
                    'text' => "بُنيان\nلتأكيد بريدك الإلكتروني وإتمام التسجيل، افتح الرابط التالي:\n{$url}\nينتهي الرابط في {$expires}.\nإذا لم تطلب التسجيل، يمكنك تجاهل هذه الرسالة.",
                ];
            }
            $delivery->provider_first_attempt_at ??= now();
            $delivery->status = 'sending';
            $delivery->provider_name = 'resend';
            $delivery->attempts_count++;
            $delivery->last_attempt_at = now();
            $delivery->save();

            return ['delivery_id' => $delivery->id, 'token_id' => $token->id, 'request' => $delivery->provider_request_json, 'key' => $delivery->idempotency_key, 'uncertain' => $uncertain];
        });

        if ($prepared === null) {
            return;
        }

        $canSend = DB::transaction(function () use ($claimed, $prepared): bool {
            $event = $this->ownedEvent($claimed);
            if ($event === null) {
                return false;
            }
            $delivery = NotificationDelivery::whereKey($prepared['delivery_id'])->lockForUpdate()->first();
            if ($delivery === null) {
                return false;
            }
            if (! $this->isActionable(ApplicationDraft::find($delivery->draft_id), AccessToken::find($prepared['token_id']))) {
                $this->stop($event, $delivery, $prepared['uncertain'] ? 'email_manual_review_required' : 'email_verification_no_longer_actionable', $prepared['uncertain']);

                return false;
            }

            return $event->lease_expires_at->gt(now()->addSeconds(25))
                && $delivery->provider_first_attempt_at?->addHours(23)->gt(now()->addSeconds(25));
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
            $delivery = NotificationDelivery::whereKey($prepared['delivery_id'])->lockForUpdate()->firstOrFail();
            if ($failure === null) {
                $delivery->update([
                    'status' => 'accepted_by_provider', 'provider_message_id' => $messageId,
                    'provider_accepted_at' => now(), 'last_error' => null,
                ]);
                $this->outbox->completeEvent($event->id, $event->lease_token);

                return;
            }

            $ambiguous = $failure->ambiguous || $prepared['uncertain'];
            if (! $failure->retryable || $event->attempts >= $event->max_attempts) {
                $this->stop($event, $delivery, $ambiguous ? 'email_manual_review_required' : $failure->getMessage(), $ambiguous);

                return;
            }
            $delivery->update([
                'status' => $ambiguous ? 'ambiguous_needs_review' : 'failed_retryable',
                'last_error' => $failure->getMessage(),
            ]);
            $this->outbox->failEvent($event->id, $event->lease_token, $failure->getMessage());
        });
    }

    private function isActionable(?ApplicationDraft $draft, ?AccessToken $token): bool
    {
        return $draft !== null && $draft->status === 'pending_verification' && $draft->expires_at->isFuture()
            && $token !== null && $token->expires_at->isFuture() && $token->revoked_at === null
            && ($token->max_uses === null || $token->uses_count < $token->max_uses);
    }

    private function ownedEvent(AutomationOutbox $claimed): ?AutomationOutbox
    {
        return AutomationOutbox::whereKey($claimed->id)
            ->where('event_type', self::EVENT_TYPE)->where('status', 'processing')
            ->where('lease_token', $claimed->lease_token)->whereNotNull('lease_token')
            ->where('lease_expires_at', '>', now())->lockForUpdate()->first();
    }

    private function stop(AutomationOutbox $event, ?NotificationDelivery $delivery, string $reason, bool $ambiguous = false): void
    {
        $delivery?->update([
            'status' => $ambiguous ? 'ambiguous_needs_review' : 'failed_permanent',
            'last_error' => $reason,
        ]);
        $event->update([
            'status' => 'failed_permanent', 'last_error' => $reason,
            'lease_token' => null, 'lease_expires_at' => null,
        ]);
    }

    private function reconcileExhaustedDeliveries(): void
    {
        $ids = AutomationOutbox::where('event_type', self::EVENT_TYPE)->where('status', 'failed_permanent')
            ->whereHas('notificationDeliveries', fn ($query) => $query->where('channel', 'email')
                ->where('message_type', 'email_verification')->whereIn('status', ['queued', 'sending', 'failed_retryable']))
            ->limit(100)->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $event = AutomationOutbox::whereKey($id)->lockForUpdate()->first();
                if ($event?->status !== 'failed_permanent') {
                    return;
                }
                $deliveries = NotificationDelivery::where('outbox_event_id', $id)
                    ->where('channel', 'email')->where('message_type', 'email_verification')
                    ->whereIn('status', ['queued', 'sending', 'failed_retryable'])->lockForUpdate()->get();
                foreach ($deliveries as $delivery) {
                    $this->stop($event, $delivery, $delivery->status === 'sending' ? 'email_manual_review_required' : 'email_retry_limit_exhausted', $delivery->status === 'sending');
                }
            });
        }
    }
}
