<?php

namespace App\Exceptions;

use App\Enums\ErrorCategory;
use RuntimeException;
use Throwable;

class ProviderException extends RuntimeException
{
    public function __construct(
        public readonly ErrorCategory $category,
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfter = null,
        public readonly bool $outcomeUnknown = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
