<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Exceptions\EmailProviderException;
use Resend\Client;
use Resend\Exceptions\ErrorException;
use Throwable;

class ResendEmailProvider
{
    public function __construct(private readonly Client $client) {}

    public function deliveryStatus(string $messageId): ?string
    {
        try {
            return match ($this->client->emails->get($messageId)->last_event) {
                'delivered', 'opened', 'clicked' => 'delivered',
                'bounced' => 'bounced',
                'failed', 'suppressed', 'canceled' => 'failed_permanent',
                default => null,
            };
        } catch (Throwable) {
            throw new EmailProviderException(true, false);
        }
    }

    /**
     * @param  array{from: string, to: list<string>, subject: string, html: string, text: string}  $request
     */
    public function send(#[\SensitiveParameter] array $request, string $idempotencyKey): string
    {
        try {
            $message = $this->client->emails->send($request, ['idempotency_key' => $idempotencyKey]);
            $id = $message->id;
            if (! is_string($id) || $id === '' || strlen($id) > 255) {
                throw new EmailProviderException(true, true);
            }

            return $id;
        } catch (ErrorException $exception) {
            $type = $exception->getErrorType();
            throw match ($type) {
                'invalid_idempotent_request' => new EmailProviderException(false, true),
                'rate_limit_exceeded', 'daily_quota_exceeded', 'monthly_quota_exceeded',
                'resource_locked' => new EmailProviderException(true, false),
                'invalid_access', 'invalid_api_key', 'invalid_attachment', 'invalid_from_address',
                'invalid_idempotency_key', 'invalid_parameter', 'invalid_region', 'method_not_allowed',
                'missing_api_key', 'missing_required_field', 'not_found', 'restricted_api_key',
                'security_error', 'validation_error' => new EmailProviderException(false, false),
                default => new EmailProviderException(true, true),
            };
        } catch (Throwable) {
            // Provider exceptions may contain credentials, URLs, or request bodies.
            throw new EmailProviderException(true, true);
        }
    }
}
