<?php

namespace App\Health\Checks;

use Illuminate\Support\Facades\Redis;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

class RedisLatencyCheck extends Check
{
    protected string $connection = 'default';

    protected float $warnMs = 3;

    protected float $failMs = 20;

    public static function connection(string $name = 'default'): static
    {
        $i = new static;
        $i->connection = $name;

        return $i;
    }

    public function run(): Result
    {
        $start = microtime(true);
        try {
            // low-level ping for timing; ignore payload
            Redis::connection($this->connection)
                ->client()
                ->ping();
        } catch (\Throwable $e) {
            return Result::make()->failed('Redis failed: '.$e->getMessage());
        }

        $ms = (microtime(true) - $start) * 1000;
        $res = Result::make()
            ->meta(['elapsed_ms' => round($ms, 2), 'connection' => $this->connection])
            ->shortSummary('Redis '.round($ms, 2).' ms');

        if ($ms > $this->failMs) {
            return $res->failed('Slow: '.round($ms, 2).' ms');
        }
        if ($ms > $this->warnMs) {
            return $res->warning('Warn: '.round($ms, 2).' ms');
        }

        return $res->ok();
    }

    public function warnWhenSlowerThan(float $ms): static
    {
        $this->warnMs = $ms;

        return $this;
    }

    public function failWhenSlowerThan(float $ms): static
    {
        $this->failMs = $ms;

        return $this;
    }
}
