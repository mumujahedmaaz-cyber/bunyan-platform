<?php

namespace App\Console\Commands;

use App\Services\Automation\VerificationEmailConsumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('bunyan:consume-verification-emails {--limit=20 : Maximum events per invocation (1-100)}')]
#[Description('Consume verification email outbox events when explicitly enabled')]
class ConsumeVerificationEmailsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VerificationEmailConsumer $consumer): int
    {
        if (! config('services.resend.verification_consumer_enabled')) {
            $this->info('Verification email consumer is disabled.');

            return self::SUCCESS;
        }
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            $this->error('Limit must be an integer between 1 and 100.');

            return self::INVALID;
        }
        try {
            $count = $consumer->consume($limit);
            $this->info("Processed {$count} verification email events.");

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Verification email consumer stopped safely. Inspect delivery states and infrastructure health before retrying.');

            return self::FAILURE;
        }
    }
}
