<?php

namespace App\Services\Approvals;

use RuntimeException;

/** A business-rule refusal. The message is safe to show to the officer. */
class ApprovalException extends RuntimeException
{
    public function __construct(string $message, public int $httpStatus = 422)
    {
        parent::__construct($message);
    }

    public static function denied(string $message): self
    {
        return new self($message, 403);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }
}
