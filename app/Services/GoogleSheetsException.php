<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

class GoogleSheetsException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $permanent = false,
        public readonly int $httpStatus = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
