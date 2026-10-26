<?php

namespace App\Jobs;

use App\Models\AutomationOutbox;
use App\Services\Telegram\SaddadAiAssistant;
use App\Services\Telegram\SaddadTelegramIntegration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnswerSaddadQuestion implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public int $tries = 1;

    public int $timeout = 40;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $sourceId,
        public readonly int $chatId,
        public readonly string $question,
        public readonly int $submittedAt,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(SaddadAiAssistant $assistant): void
    {
        $assistant->answer($this);
    }

    public function failed(?\Throwable $exception): void
    {
        $source = AutomationOutbox::find($this->sourceId);
        if ($source !== null) {
            app(SaddadTelegramIntegration::class)->reply($source, $this->chatId, SaddadAiAssistant::FAILURE, key: 'ai-answer');
        }
    }
}
