<?php

namespace App\Interfaces;

interface TaskGroup
{
    public function add(Task $task): void;

    /**
     * @param int|null $timeout Timeout in milliseconds
     * @return array<Task>
     */
    public function execute(?int $timeout = null): array;
}
