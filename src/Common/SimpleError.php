<?php

namespace App\Common;

use App\Interfaces\Error;

class SimpleError implements Error
{
    private string $message;
    private int $code;
    private bool $isTimeout;

    public function __construct(string $message, int $code = 0, bool $isTimeout = false)
    {
        $this->message = $message;
        $this->code = $code;
        $this->isTimeout = $isTimeout;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getCode(): int
    {
        return $this->code;
    }

    public function isTimeout(): bool
    {
        return $this->isTimeout;
    }
}
