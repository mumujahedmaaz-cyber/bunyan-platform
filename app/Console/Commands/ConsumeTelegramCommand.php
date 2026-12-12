<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Telegram\TelegramOutboxConsumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bunyan:consume-telegram {--limit=20 : Maximum outbox events (1-100)}')]
#[Description('Process direct Saddad Telegram updates and API operations')]
class ConsumeTelegramCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(TelegramOutboxConsumer $consumer): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            $this->error('Limit must be an integer between 1 and 100.');

            return self::INVALID;
        }
        try {
            $count = $consumer->consume($limit);
            $this->info("Processed {$count} Telegram outbox events. Inspect failed events and sanitized logs for outcomes.");

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Telegram consumer stopped. Check database, queue and outbox health.');

            return self::FAILURE;
        }
    }
}
