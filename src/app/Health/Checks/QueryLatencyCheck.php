<?php

namespace App\Health\Checks;

use Illuminate\Support\Facades\DB;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

class QueryLatencyCheck extends Check
{
    protected float $warnMs = 200; // 0.2s

    protected float $failMs = 1000; // 1s

    protected string $query = 'SELECT 1';

    public static function new(): static
    {
        return new static;
    }

    public function run(): Result
    {
        $start = microtime(true);
        try {
            DB::select($this->query);
        } catch (\Throwable $e) {
            return Result::make()->failed('Query failed: '.$e->getMessage());
        }

        $ms = (microtime(true) - $start) * 1000;

        $res = Result::make()
            ->meta(['elapsed_ms' => round($ms, 2)])
            ->shortSummary('DB '.round($ms, 1).' ms');

        if ($ms > $this->failMs) {
            return $res->failed('Slow: '.round($ms, 1).' ms');
        }
        if ($ms > $this->warnMs) {
            return $res->warning('Warn: '.round($ms, 1).' ms');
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

    public function usingQuery(string $query): static
    {
        $this->query = $query;

        return $this;
    }
}
