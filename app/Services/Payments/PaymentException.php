<?php

namespace App\Services\Payments;

use RuntimeException;

/** A payment problem that is safe to show to the officer as-is. */
class PaymentException extends RuntimeException
{
    public function __construct(string $message, private string $errorCode = 'payment_error', private int $httpStatus = 422)
    {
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
}
