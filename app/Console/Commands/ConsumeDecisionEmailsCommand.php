<?php

namespace App\Console\Commands;

use App\Services\Automation\DecisionEmailConsumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bunyan:consume-decision-emails {--limit=20 : Maximum outbox events per invocation (1-100)}')]
#[Description('Send admission decisions through the Resend outbox consumer')]
class ConsumeDecisionEmailsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(DecisionEmailConsumer $consumer): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            $this->error('Limit must be an integer between 1 and 100.');

            return self::INVALID;
        }
        try {
            $count = $consumer->consume($limit);
            $this->info("Processed {$count} decision outbox events. Check delivery statuses for provider outcomes.");

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Decision consumer stopped safely. Inspect delivery states and infrastructure health.');

            return self::FAILURE;
        }
    }
}
