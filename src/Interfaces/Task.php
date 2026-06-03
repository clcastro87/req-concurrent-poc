<?php

namespace App\Interfaces;

interface Task
{
    public function getRequestConfig(): RequestConfig;
    public function setResponse(Response $response): void;
    public function setError(Error $error): void;
    public function getResponse(): ?Response;
    public function getError(): ?Error;
    public function isCompleted(): bool;
    public function isSuccessful(): bool;
    public function isFailed(): bool;
}
