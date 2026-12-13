<?php

namespace App\Services\Payments;

use RuntimeException;

/** A failed call to the UMSC360 API, with the API's own error code when it sent one. */
class Umsc360Exception extends RuntimeException
{
    public function __construct(
        string $message,
        private string $errorCode = 'error',
        private int $httpStatus = 0,
        private array $errorPayload = [],
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    /** The "error" object the API returned (e.g. the existing reference on a duplicate). */
    public function errorPayload(): array
    {
        return $this->errorPayload;
    }

    /** Could not reach the API, or it failed on its side: the outcome of the request is unknown. */
    public function isTransient(): bool
    {
        return $this->httpStatus === 0 || $this->httpStatus >= 500;
    }
}
