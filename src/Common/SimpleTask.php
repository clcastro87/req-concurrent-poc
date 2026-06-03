<?php

namespace App\Common;

use App\Interfaces\Task;
use App\Interfaces\RequestConfig;
use App\Interfaces\Response;
use App\Interfaces\Error;

class SimpleTask implements Task
{
    private RequestConfig $requestConfig;
    private ?Response $response = null;
    private ?Error $error = null;
    private bool $completed = false;

    public function __construct(RequestConfig $requestConfig)
    {
        $this->requestConfig = $requestConfig;
    }

    public function getRequestConfig(): RequestConfig
    {
        return $this->requestConfig;
    }

    public function setResponse(Response $response): void
    {
        $this->response = $response;
        $this->completed = true;
    }

    public function setError(Error $error): void
    {
        $this->error = $error;
        $this->completed = true;
    }

    public function getResponse(): ?Response
    {
        return $this->response;
    }

    public function getError(): ?Error
    {
        return $this->error;
    }

    public function isCompleted(): bool
    {
        return $this->completed;
    }

    public function isSuccessful(): bool
    {
        return $this->completed && $this->response !== null;
    }

    public function isFailed(): bool
    {
        return $this->completed && $this->error !== null;
    }
}
