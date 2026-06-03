<?php

require_once __DIR__ . '/vendor/autoload.php';

use App\Common\SimpleRequestConfig;
use App\Common\SimpleTask;
use App\Drivers\CurlMulti\CurlMultiRequestFactory;
use App\Drivers\OptimizedCurlMulti\OptimizedCurlMultiRequestFactory;
use App\Drivers\ReactPhp\ReactPhpRequestFactory;
use App\Drivers\AmpPhp\AmpPhpRequestFactory;
use App\Drivers\Php85CurlMulti\Php85CurlMultiRequestFactory;

// Parse CLI options
$options = getopt('', ['driver:', 'server:', 'requests:', 'concurrency:']);
$driverOption = $options['driver'] ?? null;
$serverOption = $options['server'] ?? 'go';
$totalRequests = (int)($options['requests'] ?? 1000);
$concurrency = (int)($options['concurrency'] ?? 20);

// Auto-detect environment (Docker vs Local)
$inDocker = file_exists('/.dockerenv');
$port = '8081';
$serverName = 'Go';
if ($serverOption === 'go') {
    $port = '8081';
    $serverName = 'Go';
} else {
    $port = '8080';
    $serverName = 'PHP';
}

$targetHost = $inDocker ? ($serverOption === 'go' ? 'go-server' : 'php-server') : '127.0.0.1';
$baseUrl = "http://{$targetHost}:{$port}";

// Fake domains for simulating multi-API endpoints (Docker only)
$fakeDomains = [
    'go' => ['api1.test', 'api2.test', 'api3.test', 'api4.test', 'api5.test'],
    'php' => ['api1.local', 'api2.local', 'api3.local', 'api4.local', 'api5.local'],
];

// Spawning driver sub-processes for isolated measurements
if ($driverOption === null) {
    echo "\n\033[1;36m============================================================\033[0m\n";
    echo "\033[1;36m       PHP Concurrent Request Benchmarking POC CLI\033[0m\n";
    echo "\033[1;36m============================================================\033[0m\n";
    echo "Target Server: \033[1;33m" . strtoupper($serverOption) . " Server\033[0m ({$baseUrl})\n";
    echo "Requests: \033[1;32m{$totalRequests}\033[0m | Concurrency: \033[1;32m{$concurrency}\033[0m | Delays: 10ms-90ms (random)\n";
    echo "Fake Domains: \033[1;32m" . implode(', ', $fakeDomains[$serverOption]) . "\033[0m\n";
    echo "------------------------------------------------------------\n";
    echo "Running benchmarks in isolated child processes...\n\n";

    $driversToRun = [
        'curl_multi' => 'Curl Multi (Standard Loop)',
        'optimized_curl_multi' => 'Curl Multi (Optimized Select Loop)',
        'reactphp' => 'ReactPHP Http Client',
        'ampphp' => 'AmpPHP Http Client',
        'php85_curl_multi' => 'PHP 8.5 Curl Multi (get_handles + persistent share)',
    ];

    $results = [];

    foreach ($driversToRun as $driverKey => $driverName) {
        if (strpos($driverName, 'SKIPPED') !== false) {
            $results[$driverKey] = [
                'name' => $driverName,
                'time_ms' => 'N/A',
                'throughput' => 'N/A',
                'memory_kb' => 'N/A',
                'peak_kb' => 'N/A',
                'success' => 'N/A',
            ];
            continue;
        }

        echo "Executing {$driverName}... ";
        
        // Build and run command
        $cmd = PHP_BINARY . " " . escapeshellarg(__FILE__) . " --driver=" . escapeshellarg($driverKey) . " --server=" . escapeshellarg($serverOption) . " --requests=" . $totalRequests . " --concurrency=" . $concurrency;
        $output = [];
        $returnCode = 0;
        
        exec($cmd, $output, $returnCode);
        
        $outputStr = implode("\n", $output);
        $data = json_decode($outputStr, true);

        if ($returnCode === 0 && $data !== null) {
            echo "\033[0;32mOK\033[0m\n";
            $totalTimeSec = $data['time_ms'] / 1000;
            $throughput = $totalTimeSec > 0 ? number_format(($data['total_requests'] ?? $totalRequests) / $totalTimeSec, 1) : 'N/A';
            $results[$driverKey] = [
                'name' => $driverName,
                'time_ms' => number_format($data['time_ms'], 2) . ' ms',
                'throughput' => $throughput . ' req/s',
                'memory_kb' => number_format($data['memory_bytes'] / 1024, 2) . ' KB',
                'peak_kb' => number_format($data['peak_memory_bytes'] / 1024, 2) . ' KB',
                'success' => $data['success_count'] . '/' . ($data['total_requests'] ?? $totalRequests),
            ];
        } else {
            echo "\033[0;31mFAILED\033[0m\n";
            $results[$driverKey] = [
                'name' => $driverName,
                'time_ms' => 'ERR',
                'throughput' => 'ERR',
                'memory_kb' => 'ERR',
                'peak_kb' => 'ERR',
                'success' => '0/' . $totalRequests,
            ];
        }
    }

    // Print table
    echo "\n\033[1;32m+------------------------------------+----------------+-------------+----------------+----------------+---------+\033[0m\n";
    echo sprintf(
        "\033[1;32m| %-34s | %-14s | %-11s | %-14s | %-14s | %-7s |\033[0m\n",
        'Approach',
        'Time Elapsed',
        'Throughput',
        'Memory Used',
        'Peak Memory',
        'Success'
    );
    echo "\033[1;32m+------------------------------------+----------------+-------------+----------------+----------------+---------+\033[0m\n";

    foreach ($results as $res) {
        echo sprintf(
            "| %-34s | %14s | %11s | %14s | %14s | %7s |\n",
            $res['name'],
            $res['time_ms'],
            $res['throughput'],
            $res['memory_kb'],
            $res['peak_kb'],
            $res['success']
        );
    }
    echo "\033[1;32m+------------------------------------+----------------+-------------+----------------+----------------+---------+\033[0m\n\n";

    echo "\033[1;33mNote:\033[0m Memory Used is the change in memory during driver execution. Peak Memory is the total memory PHP requested.\n";
    exit(0);
}

// Child process execution
$factory = null;

switch ($driverOption) {
    case 'curl_multi':
        $factory = new CurlMultiRequestFactory();
        break;
    case 'optimized_curl_multi':
        $factory = new OptimizedCurlMultiRequestFactory();
        break;
    case 'reactphp':
        $factory = new ReactPhpRequestFactory();
        break;
    case 'ampphp':
        $factory = new AmpPhpRequestFactory();
        break;
    case 'php85_curl_multi':
        $factory = new Php85CurlMultiRequestFactory();
        break;
    default:
        fwrite(STDERR, "Unknown driver: {$driverOption}\n");
        exit(1);
}

// Generate all tasks
$delayPool = range(10, 90, 10);
$allTasks = [];
for ($i = 0; $i < $totalRequests; $i++) {
    $delay = $delayPool[array_rand($delayPool)];
    if ($inDocker) {
        $domainPool = $fakeDomains[$serverOption];
        $domain = $domainPool[array_rand($domainPool)];
        $url = "http://{$domain}:{$port}/?delay=" . $delay;
    } else {
        $url = "http://{$targetHost}:{$port}/?delay=" . $delay;
    }
    $config = new SimpleRequestConfig($url);
    $allTasks[] = new SimpleTask($config);
}

// Execute in batches (concurrency control)
gc_collect_cycles();
$startMemory = memory_get_usage();
$startTime = microtime(true);

$completedTasks = [];
$batches = array_chunk($allTasks, $concurrency);
foreach ($batches as $batch) {
    $group = $factory->create();
    foreach ($batch as $task) {
        $group->add($task);
    }
    try {
        $completed = $group->execute(5000);
        $completedTasks = array_merge($completedTasks, $completed);
    } catch (\Throwable $e) {
        fwrite(STDERR, "Batch execution failed: " . $e->getMessage() . "\n");
    }
}

$endTime = microtime(true);
$peakMemory = memory_get_peak_usage();
$elapsedTime = ($endTime - $startTime) * 1000;
$memoryUsed = memory_get_usage() - $startMemory;

$successCount = 0;
foreach ($completedTasks as $task) {
    if ($task->isSuccessful()) {
        $successCount++;
    }
}

echo json_encode([
    'time_ms' => $elapsedTime,
    'memory_bytes' => $memoryUsed,
    'peak_memory_bytes' => $peakMemory,
    'success_count' => $successCount,
    'total_requests' => $totalRequests,
]);

exit(0);
