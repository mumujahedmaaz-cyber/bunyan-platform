<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Exceptions\TelegramApiException;
use Illuminate\Support\Facades\Http;
use LogicException;
use Throwable;

class TelegramBotApi
{
    /** @param array<string, mixed> $parameters */
    public function call(string $method, #[\SensitiveParameter] array $parameters = []): array|bool
    {
        if (! in_array($method, ['getMe', 'getWebhookInfo', 'setWebhook', 'sendMessage', 'answerCallbackQuery', 'createChatInviteLink', 'approveChatJoinRequest', 'declineChatJoinRequest', 'revokeChatInviteLink'], true)) {
            throw new LogicException('Unsupported Telegram method.');
        }
        $token = (string) config('services.telegram.bot_token');
        if (! preg_match('/\A[0-9]+:[A-Za-z0-9_-]+\z/', $token)) {
            throw new TelegramApiException;
        }
        try {
            $response = Http::asJson()->connectTimeout(3)->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->post('https://api.telegram.org/bot'.$token.'/'.$method, $parameters);
            $body = $response->json();
        } catch (Throwable) {
            throw new TelegramApiException(ambiguous: true);
        }
        if (! is_array($body) || ! is_bool($body['ok'] ?? null)) {
            throw new TelegramApiException(ambiguous: true);
        }
        if ($body['ok'] !== true) {
            $code = (int) ($body['error_code'] ?? $response->status());
            throw new TelegramApiException(
                retryable: $code === 429 || $code >= 500,
                retryAfter: min(86400, max(0, (int) ($body['parameters']['retry_after'] ?? 0))),
                providerCode: $code,
            );
        }
        $result = $body['result'] ?? null;
        if (! $response->successful() || (! is_array($result) && $result !== true)) {
            throw new TelegramApiException(ambiguous: true);
        }
        if (in_array($method, ['setWebhook', 'answerCallbackQuery', 'approveChatJoinRequest', 'declineChatJoinRequest'], true) && $result !== true) {
            throw new TelegramApiException(ambiguous: true);
        }

        return $result;
    }
}
