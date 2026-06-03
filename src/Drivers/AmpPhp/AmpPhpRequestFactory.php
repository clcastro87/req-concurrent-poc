<?php

namespace App\Drivers\AmpPhp;

use App\Interfaces\ParallelRequestFactory;
use App\Interfaces\TaskGroup;

class AmpPhpRequestFactory implements ParallelRequestFactory
{
    public function create(): TaskGroup
    {
        return new AmpPhpTaskGroup();
    }
}
