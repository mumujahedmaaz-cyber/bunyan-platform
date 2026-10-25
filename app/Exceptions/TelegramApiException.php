<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

class TelegramApiException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly bool $retryable = false,
        public readonly bool $ambiguous = false,
        public readonly int $retryAfter = 0,
        public readonly int $providerCode = 0,
    ) {
        parent::__construct($ambiguous ? 'telegram_outcome_unknown' : 'telegram_request_rejected');
    }
}
