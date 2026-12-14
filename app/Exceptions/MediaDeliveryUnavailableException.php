<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class MediaDeliveryUnavailableException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 503,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
