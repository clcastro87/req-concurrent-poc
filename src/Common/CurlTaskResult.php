<?php

namespace App\Common;

use App\Interfaces\Task;

class CurlTaskResult
{
    public static function resolveEffectiveTimeoutMs(?int $groupTimeoutMs, array $options): ?int
    {
        if (isset($options[CURLOPT_TIMEOUT_MS])) {
            return (int) $options[CURLOPT_TIMEOUT_MS];
        }

        if (isset($options[CURLOPT_TIMEOUT])) {
            return (int) $options[CURLOPT_TIMEOUT] * 1000;
        }

        return $groupTimeoutMs;
    }

    public static function applyTimeoutOptions(\CurlHandle $ch, ?int $timeoutMs, array $existingOptions): void
    {
        if ($timeoutMs === null) {
            return;
        }

        if (isset($existingOptions[CURLOPT_TIMEOUT_MS]) || isset($existingOptions[CURLOPT_TIMEOUT])) {
            return;
        }

        curl_setopt($ch, CURLOPT_NOSIGNAL, true);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, $timeoutMs);
    }

    public static function applyToTask(Task $task, \CurlHandle $ch, ?int $timeoutMs): void
    {
        $errno = curl_errno($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $totalTimeMs = curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000;

        if ($errno !== CURLE_OK) {
            $task->setError(new SimpleError(
                curl_error($ch) ?: 'Request failed',
                $errno,
                $errno === CURLE_OPERATION_TIMEOUTED
            ));

            return;
        }

        if ($statusCode === 0) {
            $isTimeout = $timeoutMs !== null && $totalTimeMs >= max(0, $timeoutMs - 100);
            $task->setError(new SimpleError(
                $isTimeout ? 'Operation timed out' : 'No response received',
                $isTimeout ? CURLE_OPERATION_TIMEOUTED : 0,
                $isTimeout
            ));

            return;
        }

        $responseString = curl_multi_getcontent($ch);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headerPart = substr($responseString, 0, $headerSize);
        $bodyPart = substr($responseString, $headerSize);

        $resHeaders = [];
        foreach (explode("\r\n", trim($headerPart)) as $line) {
            if (strpos($line, ':') !== false) {
                [$key, $value] = explode(':', $line, 2);
                $resHeaders[trim($key)] = trim($value);
            }
        }

        $task->setResponse(new SimpleResponse($statusCode, $bodyPart, $resHeaders));
    }
}
