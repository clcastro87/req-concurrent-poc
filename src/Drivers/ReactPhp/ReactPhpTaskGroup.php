<?php

namespace App\Drivers\ReactPhp;

use App\Interfaces\TaskGroup;
use App\Interfaces\Task;
use App\Common\SimpleResponse;
use App\Common\SimpleError;
use React\EventLoop\Loop;
use React\Http\Browser;
use React\Http\Message\ResponseException;

class ReactPhpTaskGroup implements TaskGroup
{
    /** @var array<Task> */
    private array $tasks = [];

    public function add(Task $task): void
    {
        $this->tasks[] = $task;
    }

    public function execute(?int $timeout = null): array
    {
        if (empty($this->tasks)) {
            return [];
        }

        $browser = new Browser();

        if ($timeout !== null) {
            // timeout in seconds for ReactPHP
            $browser = $browser->withTimeout($timeout / 1000.0);
        }

        // Set up all async requests
        foreach ($this->tasks as $task) {
            $config = $task->getRequestConfig();
            $method = $config->getMethod();
            $url = $config->getUrl();
            $headers = $config->getHeaders();
            $body = $config->getBody();

            $browser->request($method, $url, $headers, $body)
                ->then(
                    function (\Psr\Http\Message\ResponseInterface $response) use ($task) {
                        $resHeaders = [];
                        foreach ($response->getHeaders() as $name => $values) {
                            $resHeaders[$name] = implode(', ', $values);
                        }
                        $task->setResponse(new SimpleResponse(
                            $response->getStatusCode(),
                            (string)$response->getBody(),
                            $resHeaders
                        ));
                    },
                    function (\Throwable $e) use ($task) {
                        if ($e instanceof ResponseException) {
                            $response = $e->getResponse();
                            $resHeaders = [];
                            foreach ($response->getHeaders() as $name => $values) {
                                $resHeaders[$name] = implode(', ', $values);
                            }
                            $task->setResponse(new SimpleResponse(
                                $response->getStatusCode(),
                                (string)$response->getBody(),
                                $resHeaders
                            ));
                        } else {
                            $isTimeout = str_contains(strtolower($e->getMessage()), 'timed out')
                                || str_contains(strtolower($e->getMessage()), 'timeout')
                                || $e->getCode() === 28;
                            $task->setError(new SimpleError(
                                $e->getMessage(),
                                $e->getCode(),
                                $isTimeout
                            ));
                        }
                    }
                );
        }

        // Run the event loop to completion (it blocks here until all requests are done)
        Loop::run();

        return $this->tasks;
    }
}
