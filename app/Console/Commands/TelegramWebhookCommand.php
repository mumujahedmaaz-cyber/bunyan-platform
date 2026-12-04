<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Telegram\TelegramBotApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bunyan:telegram-webhook {action=status : status or register}')]
#[Description('Inspect or register the direct production Saddad webhook without printing credentials')]
class TelegramWebhookCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(TelegramBotApi $api): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['status', 'register'], true)) {
            $this->error('Action must be status or register.');

            return self::INVALID;
        }
        $expectedUrl = 'https://bunyanteam.tech'.route('telegram.saddad.webhook', absolute: false);
        if ($action === 'register') {
            $secret = (string) config('services.telegram.webhook_secret');
            if (! config('services.telegram.enabled') || ! preg_match('/\A[A-Za-z0-9_-]{32,256}\z/', $secret)
                || rtrim((string) config('app.url'), '/') !== 'https://bunyanteam.tech') {
                $this->error('Registration requires TELEGRAM_BOT_ENABLED=true, APP_URL=https://bunyanteam.tech and a 32-256 character webhook secret (letters, numbers, underscore or hyphen).');

                return self::INVALID;
            }
        }
        try {
            $bot = $api->call('getMe');
            if (! is_array($bot) || ($bot['is_bot'] ?? null) !== true || ! is_string($bot['username'] ?? null)
                || ! preg_match('/\A[A-Za-z0-9_]+\z/', $bot['username'])) {
                throw new \RuntimeException('Bot identity unavailable.');
            }
            $configuredUsername = (string) config('services.telegram.bot_username');
            if ($configuredUsername !== '' && strcasecmp($configuredUsername, $bot['username']) !== 0) {
                $this->error('TELEGRAM_BOT_USERNAME does not match the configured bot token.');

                return self::FAILURE;
            }
            $this->info('Bot: @'.$bot['username']);
            if ($action === 'register') {
                $api->call('setWebhook', [
                    'url' => $expectedUrl, 'secret_token' => $secret,
                    'allowed_updates' => ['message', 'callback_query', 'chat_join_request'],
                    'drop_pending_updates' => false, 'max_connections' => 10,
                ]);
                $this->info('Webhook registration accepted by Telegram; pending updates were preserved.');
            }
            $info = $api->call('getWebhookInfo');
            if (! is_array($info)) {
                throw new \RuntimeException('Webhook status unavailable.');
            }
            $matches = ($info['url'] ?? null) === $expectedUrl;
            $this->line('Webhook matches Bunyan HTTPS endpoint: '.($matches ? 'yes' : 'no'));
            $this->line('Pending updates: '.max(0, (int) ($info['pending_update_count'] ?? 0)));
            $this->line('Telegram has a recorded delivery error: '.(isset($info['last_error_date']) ? 'yes (inspect Telegram/server health)' : 'no'));

            return $action === 'register' && ! $matches ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Telegram request failed or its result is uncertain. Inspect status before registering again. Credentials and provider response were withheld.');

            return self::FAILURE;
        }
    }
}
