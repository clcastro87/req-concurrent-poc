<?php

namespace App\Drivers\CurlMulti;

use App\Interfaces\ParallelRequestFactory;
use App\Interfaces\TaskGroup;

class CurlMultiRequestFactory implements ParallelRequestFactory
{
    public function create(): TaskGroup
    {
        return new CurlMultiTaskGroup();
    }
}
