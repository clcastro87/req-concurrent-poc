<?php

namespace App\Drivers\OptimizedCurlMulti;

use App\Interfaces\TaskGroup;
use App\Interfaces\Task;
use App\Common\SimpleResponse;
use App\Common\SimpleError;

class OptimizedCurlMultiTaskGroup implements TaskGroup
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

        $mh = curl_multi_init();
        curl_multi_setopt($mh, CURLMOPT_MAX_TOTAL_CONNECTIONS, 50);
        curl_multi_setopt($mh, CURLMOPT_MAX_HOST_CONNECTIONS, 30);
        $chList = [];

        foreach ($this->tasks as $index => $task) {
            $config = $task->getRequestConfig();
            $ch = curl_init();

            curl_setopt($ch, CURLOPT_URL, $config->getUrl());
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, true);

            // Handle Method
            $method = strtoupper($config->getMethod());
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $config->getBody());
            } elseif ($method !== 'GET') {
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
                if (!empty($config->getBody())) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $config->getBody());
                }
            }

            // Handle Headers
            $headers = [];
            foreach ($config->getHeaders() as $name => $value) {
                $headers[] = "$name: $value";
            }
            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }

            // Handle Options (timeouts, etc.)
            $options = $config->getOptions();
            foreach ($options as $optKey => $optVal) {
                curl_setopt($ch, $optKey, $optVal);
            }

            // Apply global timeout if set and not overridden
            if ($timeout !== null && !isset($options[CURLOPT_TIMEOUT_MS]) && !isset($options[CURLOPT_TIMEOUT])) {
                curl_setopt($ch, CURLOPT_TIMEOUT_MS, $timeout);
            }

            curl_multi_add_handle($mh, $ch);
            $chList[$index] = $ch;
        }

        // Optimized execution loop using curl_multi_select
        $active = null;
        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) {
                // Wait for activity on any curl-connection, blocking temporarily.
                if (curl_multi_select($mh) === -1) {
                    usleep(10);
                }
            }
        } while ($active && $status === CURLM_OK);

        // Process results
        foreach ($this->tasks as $index => $task) {
            $ch = $chList[$index];
            $errno = curl_errno($ch);

            if ($errno !== CURLE_OK) {
                $errorMsg = curl_error($ch);
                $isTimeout = ($errno === CURLE_OPERATION_TIMEOUTED);
                $task->setError(new SimpleError($errorMsg, $errno, $isTimeout));
            } else {
                $responseString = curl_multi_getcontent($ch);
                $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);

                $headerPart = substr($responseString, 0, $headerSize);
                $bodyPart = substr($responseString, $headerSize);

                // Parse headers
                $resHeaders = [];
                $lines = explode("\r\n", trim($headerPart));
                foreach ($lines as $line) {
                    if (strpos($line, ':') !== false) {
                        list($key, $value) = explode(':', $line, 2);
                        $resHeaders[trim($key)] = trim($value);
                    }
                }

                $task->setResponse(new SimpleResponse($statusCode, $bodyPart, $resHeaders));
            }

            curl_multi_remove_handle($mh, $ch);
        }

        curl_multi_close($mh);

        return $this->tasks;
    }
}
