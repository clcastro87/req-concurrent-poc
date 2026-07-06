<?php

require_once __DIR__ . '/vendor/autoload.php';

use App\Common\SimpleRequestConfig;
use App\Common\SimpleTask;
use App\Interfaces\ParallelRequestFactory;

$options = getopt('', ['driver:', 'server:', 'test:']);
$driverOption = $options['driver'] ?? 'optimized_curl_multi';
$serverOption = $options['server'] ?? 'go';
$testOption = $options['test'] ?? 'all';

$inDocker = file_exists('/.dockerenv');
$port = $serverOption === 'go' ? '8081' : '8080';
$targetHost = $inDocker ? ($serverOption === 'go' ? 'go-server' : 'php-server') : '127.0.0.1';
$baseUrl = "http://{$targetHost}:{$port}";

$factory = match ($driverOption) {
    'curl_multi' => new App\Drivers\CurlMulti\CurlMultiRequestFactory(),
    'optimized_curl_multi' => new App\Drivers\OptimizedCurlMulti\OptimizedCurlMultiRequestFactory(),
    'reactphp' => new App\Drivers\ReactPhp\ReactPhpRequestFactory(),
    'ampphp' => new App\Drivers\AmpPhp\AmpPhpRequestFactory(),
    'php85_curl_multi' => new App\Drivers\Php85CurlMulti\Php85CurlMultiRequestFactory(),
    default => throw new InvalidArgumentException("Unknown driver: {$driverOption}"),
};

$curlDrivers = ['curl_multi', 'optimized_curl_multi', 'php85_curl_multi'];
$isCurlDriver = in_array($driverOption, $curlDrivers, true);

$failures = 0;

function assertTrue(bool $condition, string $message): void
{
    global $failures;
    if ($condition) {
        echo "  [OK] {$message}\n";
        return;
    }

    echo "  [FAIL] {$message}\n";
    $failures++;
}

function runGroup(ParallelRequestFactory $factory, array $delays, int $timeoutMs, string $baseUrl): array
{
    $group = $factory->create();
    foreach ($delays as $delay) {
        $group->add(new SimpleTask(new SimpleRequestConfig("{$baseUrl}/?delay={$delay}")));
    }

    $start = microtime(true);
    $tasks = $group->execute($timeoutMs);

    return [
        'tasks' => $tasks,
        'elapsed_ms' => (microtime(true) - $start) * 1000,
    ];
}

echo "Verification: driver={$driverOption} server={$baseUrl}\n";
echo str_repeat('=', 72) . "\n";

if ($testOption === 'all' || $testOption === 'timeout') {
    echo "Test: timeout enforcement\n";

    $timeoutMs = 500;
    $cases = [
        ['delay' => 50, 'expect' => 'success'],
        ['delay' => 5000, 'expect' => 'timeout'],
        ['delay' => 100, 'expect' => 'success'],
    ];

    $group = $factory->create();
    foreach ($cases as $case) {
        $group->add(new SimpleTask(new SimpleRequestConfig("{$baseUrl}/?delay={$case['delay']}")));
    }

    $start = microtime(true);
    $tasks = $group->execute($timeoutMs);
    $elapsedMs = (microtime(true) - $start) * 1000;

    foreach ($tasks as $i => $task) {
        $case = $cases[$i];
        $status = $task->isSuccessful()
            ? 'success'
            : ($task->getError()?->isTimeout() ? 'timeout' : 'error');

        assertTrue(
            $status === $case['expect'],
            sprintf(
                'delay=%4dms expect=%s got=%s (%s)',
                $case['delay'],
                $case['expect'],
                $status,
                $task->isSuccessful()
                    ? "HTTP {$task->getResponse()->getStatusCode()}"
                    : $task->getError()->getMessage()
            )
        );
    }

    assertTrue($elapsedMs < 2000, sprintf('wall time %.0fms < 2000ms (timeout respected)', $elapsedMs));
    echo "\n";
}

if ($testOption === 'all' || $testOption === 'concurrency') {
    echo "Test: concurrent execution (not sequential)\n";

    $delays = [50, 50, 50, 2000, 2000];
    $result = runGroup($factory, $delays, 5000, $baseUrl);
    $successCount = count(array_filter($result['tasks'], fn ($t) => $t->isSuccessful()));

    assertTrue($successCount === count($delays), sprintf('%d/%d requests succeeded', $successCount, count($delays)));
    assertTrue(
        $result['elapsed_ms'] < 3500,
        sprintf('wall time %.0fms < 3500ms (parallel, not ~4100ms sequential)', $result['elapsed_ms'])
    );
    echo "\n";
}

if ($testOption === 'all' || $testOption === 'per-request-timeout') {
    if (!$isCurlDriver) {
        echo "Test: per-request timeout override (skipped for {$driverOption})\n\n";
    } else {
        echo "Test: per-request timeout override\n";

        $group = $factory->create();
        $group->add(new SimpleTask(new SimpleRequestConfig(
            "{$baseUrl}/?delay=3000",
            'GET',
            [],
            '',
            [CURLOPT_TIMEOUT_MS => 200, CURLOPT_NOSIGNAL => true]
        )));

        $start = microtime(true);
        $tasks = $group->execute(5000);
        $elapsedMs = (microtime(true) - $start) * 1000;
        $task = $tasks[0];

        assertTrue($task->isFailed(), 'request failed as expected');
        assertTrue($task->getError()?->isTimeout() === true, 'failure classified as timeout');
        assertTrue($elapsedMs < 1000, sprintf('wall time %.0fms < 1000ms (200ms per-request timeout)', $elapsedMs));
        echo "\n";
    }
}

if ($testOption === 'all' || $testOption === 'io-efficiency') {
    if (!in_array($driverOption, ['curl_multi', 'optimized_curl_multi'], true)) {
        echo "Test: io-efficiency (skipped for {$driverOption})\n\n";
    } else {
        echo "Test: io-efficiency (lower CPU during I/O wait is better)\n";

        $cpuBefore = getrusage();
        $t0 = microtime(true);
        runGroup($factory, array_fill(0, 20, 200), 5000, $baseUrl);
        $wall = (microtime(true) - $t0) * 1000;
        $cpuAfter = getrusage();
        $cpuUserMs = ($cpuAfter['ru_utime.tv_sec'] - $cpuBefore['ru_utime.tv_sec']) * 1000
            + ($cpuAfter['ru_utime.tv_usec'] - $cpuBefore['ru_utime.tv_usec']) / 1000;
        $ratio = $wall > 0 ? $cpuUserMs / $wall : 0;

        echo sprintf("  wall=%.0fms cpu_user=%.0fms ratio=%.2f\n", $wall, $cpuUserMs, $ratio);
        assertTrue($ratio < 0.15, sprintf('cpu/wall ratio %.2f < 0.15 (efficient I/O wait)', $ratio));
        echo "\n";
    }
}

echo str_repeat('=', 72) . "\n";
if ($failures === 0) {
    echo "All checks passed.\n";
    exit(0);
}

echo "{$failures} check(s) failed.\n";
exit(1);
