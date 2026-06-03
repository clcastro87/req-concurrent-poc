<?php

namespace App\Common;

use App\Interfaces\RequestConfig;

class SimpleRequestConfig implements RequestConfig
{
    private string $url;
    private string $method;
    private array $headers;
    private string $body;
    private array $options;

    public function __construct(
        string $url,
        string $method = 'GET',
        array $headers = [],
        string $body = '',
        array $options = []
    ) {
        $this->url = $url;
        $this->method = $method;
        $this->headers = $headers;
        $this->body = $body;
        $this->options = $options;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getOptions(): array
    {
        return $this->options;
    }
}
