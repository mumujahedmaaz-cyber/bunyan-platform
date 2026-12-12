<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Exceptions\EmailProviderException;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Unified email sender backed by Laravel's native Mail subsystem.
 * Works locally out of the box with MAIL_MAILER=log and seamlessly switches
 * to SMTP / Resend / Mailgun via .env in production.
 */
class ResendEmailProvider
{
    public function deliveryStatus(string $messageId): ?string
    {
        return $messageId !== '' ? 'delivered' : null;
    }

    /**
     * @param  array{from?: string, to: list<string>, subject: string, html: string, text?: string}  $request
     */
    public function send(#[\SensitiveParameter] array $request, string $idempotencyKey): string
    {
        try {
            $to = $request['to'] ?? [];
            $subject = (string) ($request['subject'] ?? 'منصة بنيان');
            $html = (string) ($request['html'] ?? '');

            Mail::html($html, function (Message $message) use ($to, $subject, $idempotencyKey): void {
                $fromAddress = config('mail.from.address');
                $fromName = config('mail.from.name');
                if (is_string($fromAddress) && $fromAddress !== '') {
                    $message->from($fromAddress, is_string($fromName) ? $fromName : null);
                }

                $message->to($to)->subject($subject);
                $message->getHeaders()->addTextHeader('X-Bunyan-Idempotency-Key', $idempotencyKey);
            });

            return 'laravel-mail-'.Str::uuid()->toString();
        } catch (Throwable) {
            throw new EmailProviderException(true, false);
        }
    }

    /**
     * Send an email immediately via Laravel Mail and synchronize tracking records.
     */
    public function deliverNow(
        string $to,
        string $subject,
        string $html,
        string $idempotencyKey,
        ?NotificationDelivery $delivery = null,
        ?AutomationOutbox $outbox = null,
    ): bool {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $delivery?->update([
                'status' => 'failed_permanent',
                'last_error' => 'Invalid recipient email address.',
            ]);
            $outbox?->update([
                'status' => 'failed_permanent',
                'last_error' => 'Invalid recipient email address.',
            ]);

            return false;
        }

        try {
            $delivery?->update([
                'provider_name' => 'laravel_mail',
                'provider_first_attempt_at' => $delivery->provider_first_attempt_at ?? now(),
                'attempts_count' => ($delivery->attempts_count ?? 0) + 1,
                'last_attempt_at' => now(),
            ]);

            $messageId = $this->send([
                'to' => [$to],
                'subject' => $subject,
                'html' => $html,
            ], $idempotencyKey);

            $delivery?->update([
                'status' => 'accepted_by_provider',
                'provider_name' => 'laravel_mail',
                'provider_message_id' => $messageId,
                'provider_accepted_at' => now(),
                'last_error' => null,
            ]);

            $outbox?->update([
                'status' => 'completed',
                'processed_at' => now(),
                'last_error' => null,
                'lease_token' => null,
                'lease_expires_at' => null,
            ]);

            return true;
        } catch (Throwable $e) {
            report($e);

            $delivery?->update([
                'status' => 'failed_retryable',
                'last_error' => $e->getMessage(),
            ]);

            $outbox?->update([
                'status' => 'failed_retryable',
                'last_error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
