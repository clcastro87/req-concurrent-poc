<?php

namespace App\Benchmarks;

use App\Common\SimpleRequestConfig;
use App\Common\SimpleTask;
use App\Drivers\CurlMulti\CurlMultiRequestFactory;
use App\Drivers\OptimizedCurlMulti\OptimizedCurlMultiRequestFactory;
use App\Drivers\ReactPhp\ReactPhpRequestFactory;
use App\Drivers\AmpPhp\AmpPhpRequestFactory;
use App\Drivers\Php85CurlMulti\Php85CurlMultiRequestFactory;

/**
 * @BeforeMethods({"init"})
 * @Revs(1)
 * @Iterations(3)
 * @OutputTimeUnit("milliseconds")
 */
class ParallelRequestBench
{
    private string $baseUrl;
    private array $delays = [10, 100, 200, 300, 400, 500, 600, 700, 800, 900];

    public function init(): void
    {
        $inDocker = file_exists('/.dockerenv');
        // Default to Go server for benchmarks
        $targetHost = $inDocker ? 'go-server:8081' : '127.0.0.1:8081';
        $this->baseUrl = "http://{$targetHost}";
    }

    public function benchCurlMulti(): void
    {
        $factory = new CurlMultiRequestFactory();
        $this->runBenchmark($factory);
    }

    public function benchOptimizedCurlMulti(): void
    {
        $factory = new OptimizedCurlMultiRequestFactory();
        $this->runBenchmark($factory);
    }

    public function benchReactPhp(): void
    {
        $factory = new ReactPhpRequestFactory();
        $this->runBenchmark($factory);
    }

    public function benchAmpPhp(): void
    {
        $factory = new AmpPhpRequestFactory();
        $this->runBenchmark($factory);
    }

    public function benchPhp85CurlMulti(): void
    {
        $factory = new Php85CurlMultiRequestFactory();
        $this->runBenchmark($factory);
    }


    private function runBenchmark($factory): void
    {
        $group = $factory->create();
        foreach ($this->delays as $delay) {
            $url = $this->baseUrl . "/?delay=" . $delay;
            $config = new SimpleRequestConfig($url);
            $group->add(new SimpleTask($config));
        }
        $group->execute(5000);
    }
}
