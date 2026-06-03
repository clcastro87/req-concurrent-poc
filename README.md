# req-concurrent-poc

This project investigates the performance of concurrent requests using different approaches in PHP trying to find a good replacement for curl_multi.

We need to configure a PHPBench test suite to basically compare cpu and memory usage when replacing a generic logic and the initial curl_multi with a reactphp/http alternative, and then an async native php curl implementation.

For the benchmark:

1. Create a synthetic endpoint service using PHP built in server. This service should return a JSON response with the current time and an identifier.
2. The endpoint should be accessible via HTTP GET.
3. The endpoint should accept a parameter `delay` that will make the service wait for the given delay in seconds before returning the response.
4. Create a PHP script that will make 10 requests to the endpoint with different delay values (10, 100, 200, 300, 400, 500, 600, 700, 800, 900 milliseconds).
5. This script must compare the time elapsed to complete all requests for all approaches and also the memory used.

Evaluate the possibility to use as webserver to send request a basic go application with hello world but the same behevioir of the delays, this app should use something really high throughput like fasthttp.


## Approaches to evaluate

- curl multi exec from php
- reactphp/http
- amphp/http-client
- swoole/http-client
- php-curl with curl_multi_select with a more optimized manual loop

## Goal

The idea is to find an alternative to curl_multi that is more performant and uses less memory. We are not expecting to find something that is significantly better than curl_multi, but we are looking for something that is at least as good as curl_multi and is easier to use. It is also important to consider that the solution should be easy to integrate in our existing codebase.

The current issue we currently face is the lack of a good http client for php to perform concurrent requests. We have high memory consumption and performance degradation when using a large number of concurrent requests.

## Results

The benchmark was executed against a Go-based `fasthttp` delay server simulating concurrent requests with delays from 10ms to 900ms. Below are the average metrics recorded using **PHPBench** (3 iterations):

| Approach | Average Execution Time | Peak Memory | Memory Overhead vs. Native | CPU/IO Block Efficiency |
|---|---|---|---|---|
| **Curl Multi (Standard Loop)** | ~908 ms | 1.45 MB | Baseline (1.0x) | **Low** (Busy waits / spins CPU cycles) |
| **Curl Multi (Optimized Select)** | ~907 ms | 1.45 MB | Baseline (1.0x) | **High** (Blocks cleanly on sockets) |
| **ReactPHP Http Client** | ~935 ms | 3.23 MB | ~2.2x memory | **High** (Event-loop driven) |
| **AmpPHP Http Client** | ~961 ms | 5.85 MB | ~4.0x memory | **High** (Fiber-driven concurrency) |

### Key Takeaways

1. **Concurrency Validation**:
   All 4 approaches successfully executed requests in parallel. The total execution time is bounded by the maximum delay (900ms) rather than the sum of all delays (4.51 seconds).
   
2. **Memory Footprint**:
   - Native `curl_multi` is the most memory-efficient (~1.45 MB peak memory).
   - **ReactPHP** has a low memory overhead (~3.23 MB peak memory), adding only ~1.78 MB of object allocations.
   - **AmpPHP** consumes the most memory (~5.85 MB peak memory) due to PHP Fiber call-stacks and Revolt event-loop orchestration, but is still very light in absolute terms.

3. **CPU Efficiency**:
   - The **Standard Curl Multi** loop uses busy-waiting (`usleep`), which spins the CPU while waiting for IO.
   - **Optimized Curl Multi** uses `curl_multi_select` to block the process until there is socket activity, saving CPU cycles.
   - Both **ReactPHP** and **AmpPHP** are highly CPU-efficient, utilizing non-blocking socket streams registered to their respective event loops.

### Recommendation
- **For simple/isolated tasks**: **Curl Multi (Optimized)** remains the best option due to zero dependencies and minimal memory.
- **For rich application flow / ease of integration**: **ReactPHP** is highly recommended as it balances performance, low memory overhead, and a robust Promise-based ecosystem.
- **For modern fiber-based codebase**: **AmpPHP** provides the best Developer Experience (DX) by avoiding "callback hell" or Promise chains, allowing asynchronous code to be written sequentially using PHP Fibers.

## Generic API

```php

interface ParallelRequestFactory
{
    public function create(): TaskGroup;
}

interface TaskGroup
{
    public function add(Task $task): void;
    public function execute(?int $timeout = null): array<Task>;
}

interface Task
{
    public function getRequestConfig(): RequestConfig;
    public function setResponse(Response $response): void;
    public function setError(Error $error): void;
    public function getResponse(): ?Response;
    public function getError(): ?Error;
    public function isCompleted(): bool;
    public function isSuccessful(): bool;
    public function isFailed(): bool;
}

interface Response
{
    public function getStatusCode(): int;
    public function getBody(): string;
    public function getHeaders(): array;
}

interface Error
{
    public function getMessage(): string;
    public function getCode(): int;
    public function isTimeout(): bool;
}

interface RequestConfig
{
    public function getUrl(): string;
    public function getMethod(): string;
    public function getHeaders(): array;
    public function getBody(): string;
    public function getOptions(): array;
}

```