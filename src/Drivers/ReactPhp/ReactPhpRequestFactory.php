<?php

namespace App\Drivers\ReactPhp;

use App\Interfaces\ParallelRequestFactory;
use App\Interfaces\TaskGroup;

class ReactPhpRequestFactory implements ParallelRequestFactory
{
    public function create(): TaskGroup
    {
        return new ReactPhpTaskGroup();
    }
}
