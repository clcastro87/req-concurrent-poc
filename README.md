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
- php-curl with curl_multi_select with a more optimized manual loop

## Goal

The idea is to find an alternative to curl_multi that is more performant and uses less memory. We are not expecting to find something that is significantly better than curl_multi, but we are looking for something that is at least as good as curl_multi and is easier to use. It is also important to consider that the solution should be easy to integrate in our existing codebase.

The current issue we currently face is the lack of a good http client for php to perform concurrent requests. We have high memory consumption and performance degradation when using a large number of concurrent requests.

## Results

The benchmark was executed against a Go-based `fasthttp` delay server simulating 1000 concurrent requests (concurrency 20, random delays 10-90ms). Each request targets a fake domain (`api1-5.test`) resolved via `/etc/hosts` to the Go server container, simulating a real-world multi-API scenario. Below are the metrics recorded using isolated sub-process execution (Docker, PHP 8.5):

| Approach | Execution Time | Throughput | Memory Used | Peak Memory | Success |
|---|---|---|---|---|---|
| **Curl Multi (Standard Loop)** | 4,775.62 ms | 209.4 req/s | 997.93 KB | 2,544.26 KB | 1000/1000 |
| **Curl Multi (Optimized Select)** | 4,764.19 ms | 209.9 req/s | 998.71 KB | 2,545.15 KB | 1000/1000 |
| **ReactPHP Http Client** | 5,196.73 ms | 192.4 req/s | 2,543.10 KB | 5,953.88 KB | 1000/1000 |
| **AmpPHP Http Client** | 5,213.32 ms | 191.8 req/s | 4,256.02 KB | 8,439.59 KB | 1000/1000 |
| **PHP 8.5 Curl Multi (get_handles + persistent share)** | 4,567.65 ms | 218.9 req/s | 999.66 KB | 2,546.31 KB | 1000/1000 |

### Key Takeaways

1. **Concurrency Validation**:
   All 5 approaches successfully executed 1000 requests in parallel batches. The total execution time is bounded by the batch max delay (~90ms × 50 batches ≈ 4.5s).
   
2. **Memory Footprint**:
   - Native `curl_multi` drivers are the most memory-efficient (~2.54 MB peak, ~998 KB delta).
   - **PHP 8.5 Curl Multi** matches curl_multi in memory usage while providing higher throughput via `curl_share_init_persistent()` connection reuse across fake domains.
   - **ReactPHP** has moderate overhead (~5.95 MB peak, ~2.54 MB delta).
   - **AmpPHP** consumes the most memory (~8.44 MB peak, ~4.26 MB delta) due to PHP Fiber call-stacks and Revolt event-loop orchestration.

3. **CPU Efficiency**:
   - The **Standard Curl Multi** loop uses busy-waiting (`usleep`), which spins the CPU while waiting for IO.
   - **Optimized Curl Multi** and **PHP 8.5 Curl Multi** use `curl_multi_select` to block cleanly on socket activity, saving CPU cycles.
   - Both **ReactPHP** and **AmpPHP** are highly CPU-efficient, utilizing non-blocking socket streams registered to their respective event loops.

### Recommendation
- **For simple/isolated tasks**: **Curl Multi (Optimized)** or **PHP 8.5 Curl Multi** — zero dependencies, minimal memory. The PHP 8.5 variant adds cleaner handle management and cross-request connection reuse.
- **For rich application flow / ease of integration**: **ReactPHP** — balances performance, low memory overhead, and a robust Promise-based ecosystem.
- **For modern fiber-based codebase**: **AmpPHP** — best Developer Experience (DX), allows asynchronous code to be written sequentially using PHP Fibers.

## Running the Benchmarks

### Prerequisites
- Docker and Docker Compose

### Quick Run (Go Server)
```bash
# Start the Go delay server and run all drivers
docker compose run --rm benchmark php benchmark.php
```

### With PHP Built-in Server
```bash
docker compose run --rm benchmark php benchmark.php --server=php
```

### Single Driver
```bash
docker compose run --rm benchmark php benchmark.php --driver=curl_multi
docker compose run --rm benchmark php benchmark.php --driver=optimized_curl_multi
docker compose run --rm benchmark php benchmark.php --driver=reactphp
docker compose run --rm benchmark php benchmark.php --driver=ampphp
docker compose run --rm benchmark php benchmark.php --driver=php85_curl_multi
```

### Available Options
| Flag | Values | Default | Description |
|---|---|---|---|
| `--driver` | `curl_multi`, `optimized_curl_multi`, `reactphp`, `ampphp`, `php85_curl_multi` | all | Run a single driver |
| `--server` | `go`, `php` | `go` | Backend server type |
| `--requests` | int | 1000 | Total number of requests |
| `--concurrency` | int | 20 | Concurrent requests per batch |

### Fake Domains
When run inside Docker, each request targets a fake domain to simulate real-world multi-API scenarios:

- **Go server**: `api1-5.test` → `172.20.0.10`
- **PHP server**: `api1-5.local` → `172.20.0.11`

### PHPBench
```bash
docker compose run --rm benchmark php ./vendor/bin/phpbench run --report=aggregate
```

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