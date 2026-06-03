<?php

namespace App\Drivers\OptimizedCurlMulti;

use App\Interfaces\ParallelRequestFactory;
use App\Interfaces\TaskGroup;

class OptimizedCurlMultiRequestFactory implements ParallelRequestFactory
{
    public function create(): TaskGroup
    {
        return new OptimizedCurlMultiTaskGroup();
    }
}
