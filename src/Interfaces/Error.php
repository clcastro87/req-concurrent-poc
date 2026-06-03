<?php

namespace App\Interfaces;

interface Error
{
    public function getMessage(): string;
    public function getCode(): int;
    public function isTimeout(): bool;
}
