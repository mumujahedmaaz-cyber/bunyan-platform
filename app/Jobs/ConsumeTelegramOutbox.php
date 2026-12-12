<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Telegram\TelegramOutboxConsumer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ConsumeTelegramOutbox implements ShouldQueue
{
    use Queueable;

    public int $timeout = 45;

    public int $tries = 3;

    public array $backoff = [30, 60, 120];

    /**
     * Execute the job.
     */
    public function handle(TelegramOutboxConsumer $consumer): void
    {
        $consumer->consume();
    }
}
