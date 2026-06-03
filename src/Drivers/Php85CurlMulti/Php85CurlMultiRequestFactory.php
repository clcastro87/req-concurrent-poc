<?php

namespace App\Drivers\Php85CurlMulti;

use App\Interfaces\ParallelRequestFactory;
use App\Interfaces\TaskGroup;

class Php85CurlMultiRequestFactory implements ParallelRequestFactory
{
    public function create(): TaskGroup
    {
        return new Php85CurlMultiTaskGroup();
    }
}
