<?php

namespace App\Interfaces;

interface ParallelRequestFactory
{
    public function create(): TaskGroup;
}
