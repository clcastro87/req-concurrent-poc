<?php

namespace App\Interfaces;

interface Response
{
    public function getStatusCode(): int;
    public function getBody(): string;
    public function getHeaders(): array;
}
