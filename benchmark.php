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
$options = getopt('', ['driver:', 'server:']);
$driverOption = $options['driver'] ?? null;
$serverOption = $options['server'] ?? 'go';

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

// Delays in milliseconds as specified in README
$delays = [10, 100, 200, 300, 400, 500, 600, 700, 800, 900];

// Spawning driver sub-processes for isolated measurements
if ($driverOption === null) {
    echo "\n\033[1;36m============================================================\033[0m\n";
    echo "\033[1;36m       PHP Concurrent Request Benchmarking POC CLI\033[0m\n";
    echo "\033[1;36m============================================================\033[0m\n";
    echo "Target Server: \033[1;33m" . strtoupper($serverOption) . " Server\033[0m ({$baseUrl})\n";
    echo "Requests Count: \033[1;32m" . count($delays) . " requests\033[0m with delays (10ms to 900ms)\n";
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
                'memory_kb' => 'N/A',
                'peak_kb' => 'N/A',
                'success' => 'N/A',
            ];
            continue;
        }

        echo "Executing {$driverName}... ";
        
        // Build and run command
        $cmd = PHP_BINARY . " " . escapeshellarg(__FILE__) . " --driver=" . escapeshellarg($driverKey) . " --server=" . escapeshellarg($serverOption);
        $output = [];
        $returnCode = 0;
        
        exec($cmd, $output, $returnCode);
        
        $outputStr = implode("\n", $output);
        $data = json_decode($outputStr, true);

        if ($returnCode === 0 && $data !== null) {
            echo "\033[0;32mOK\033[0m\n";
            $results[$driverKey] = [
                'name' => $driverName,
                'time_ms' => number_format($data['time_ms'], 2) . ' ms',
                'memory_kb' => number_format($data['memory_bytes'] / 1024, 2) . ' KB',
                'peak_kb' => number_format($data['peak_memory_bytes'] / 1024, 2) . ' KB',
                'success' => $data['success_count'] . '/' . count($delays),
            ];
        } else {
            echo "\033[0;31mFAILED\033[0m\n";
            $results[$driverKey] = [
                'name' => $driverName,
                'time_ms' => 'ERR',
                'memory_kb' => 'ERR',
                'peak_kb' => 'ERR',
                'success' => '0/' . count($delays),
            ];
        }
    }

    // Print table
    echo "\n\033[1;32m+------------------------------------+----------------+----------------+----------------+---------+\033[0m\n";
    echo sprintf(
        "\033[1;32m| %-34s | %-14s | %-14s | %-14s | %-7s |\033[0m\n",
        'Approach',
        'Time Elapsed',
        'Memory Used',
        'Peak Memory',
        'Success'
    );
    echo "\033[1;32m+------------------------------------+----------------+----------------+----------------+---------+\033[0m\n";

    foreach ($results as $res) {
        echo sprintf(
            "| %-34s | %14s | %14s | %14s | %7s |\n",
            $res['name'],
            $res['time_ms'],
            $res['memory_kb'],
            $res['peak_kb'],
            $res['success']
        );
    }
    echo "\033[1;32m+------------------------------------+----------------+----------------+----------------+---------+\033[0m\n\n";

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

// Build task group
$group = $factory->create();
foreach ($delays as $delay) {
    if ($inDocker) {
        $domainPool = $fakeDomains[$serverOption];
        $domain = $domainPool[array_rand($domainPool)];
        $url = "http://{$domain}:{$port}/?delay=" . $delay;
    } else {
        $url = "http://{$targetHost}:{$port}/?delay=" . $delay;
    }
    $config = new SimpleRequestConfig($url);
    $group->add(new SimpleTask($config));
}

// Measure time and memory
gc_collect_cycles();
$startMemory = memory_get_usage();
$startTime = microtime(true);

$tasks = [];
try {
    $tasks = $group->execute(5000); // 5s timeout
} catch (\Throwable $e) {
    fwrite(STDERR, "Execution failed: " . $e->getMessage() . "\n");
    exit(1);
}

$endTime = microtime(true);
$peakMemory = memory_get_peak_usage();
$elapsedTime = ($endTime - $startTime) * 1000;
$memoryUsed = memory_get_usage() - $startMemory;

$successCount = 0;
foreach ($tasks as $task) {
    if ($task->isSuccessful()) {
        $successCount++;
    }
}

echo json_encode([
    'time_ms' => $elapsedTime,
    'memory_bytes' => $memoryUsed,
    'peak_memory_bytes' => $peakMemory,
    'success_count' => $successCount,
]);

exit(0);
