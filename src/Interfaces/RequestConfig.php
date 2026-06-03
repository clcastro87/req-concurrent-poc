<?php

namespace App\Interfaces;

interface RequestConfig
{
    public function getUrl(): string;
    public function getMethod(): string;
    public function getHeaders(): array;
    public function getBody(): string;
    public function getOptions(): array;
}
