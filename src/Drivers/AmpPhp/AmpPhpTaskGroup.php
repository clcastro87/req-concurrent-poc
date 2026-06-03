<?php

namespace App\Drivers\AmpPhp;

use App\Interfaces\TaskGroup;
use App\Interfaces\Task;
use App\Common\SimpleResponse;
use App\Common\SimpleError;
use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\Request;
use Amp\TimeoutCancellation;
use Amp\CancelledException;
use function Amp\async;
use function Amp\Future\awaitAll;

class AmpPhpTaskGroup implements TaskGroup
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

        $client = HttpClientBuilder::buildDefault();
        $futures = [];

        foreach ($this->tasks as $task) {
            $config = $task->getRequestConfig();
            $method = $config->getMethod();
            $url = $config->getUrl();
            $headers = $config->getHeaders();
            $body = $config->getBody();

            $request = new Request($url, $method);

            foreach ($headers as $name => $value) {
                $request->setHeader($name, $value);
            }

            if (!empty($body)) {
                $request->setBody($body);
            }

            $cancellation = $timeout !== null ? new TimeoutCancellation($timeout / 1000.0) : null;

            $futures[] = async(function () use ($client, $request, $task, $cancellation) {
                try {
                    $response = $client->request($request, $cancellation);
                    
                    $bodyStream = $response->getBody();
                    $bodyContent = '';
                    while (null !== ($chunk = $bodyStream->read())) {
                        $bodyContent .= $chunk;
                    }

                    $resHeaders = [];
                    foreach ($response->getHeaders() as $name => $values) {
                        $resHeaders[$name] = implode(', ', $values);
                    }

                    $task->setResponse(new SimpleResponse(
                        $response->getStatus(),
                        $bodyContent,
                        $resHeaders
                    ));
                } catch (\Throwable $e) {
                    $isTimeout = ($e instanceof CancelledException || strpos(strtolower($e->getMessage()), 'timeout') !== false || $e->getCode() === 28);
                    $task->setError(new SimpleError(
                        $e->getMessage(),
                        $e->getCode(),
                        $isTimeout
                    ));
                }
            });
        }

        awaitAll($futures);

        return $this->tasks;
    }
}
