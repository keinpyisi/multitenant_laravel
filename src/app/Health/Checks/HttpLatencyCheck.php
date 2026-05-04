<?php

namespace App\Health\Checks;

use Illuminate\Support\Facades\Http;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

class HttpLatencyCheck extends Check
{
    protected string $url;

    protected float $warnMs = 300;

    protected float $failMs = 2000;

    protected float $timeout = 5.0; // seconds

    protected array $headers = [];

    protected ?bool $verifyTls = null;

    public static function url(string $url): static
    {
        $i = new static;
        $i->url = $url;

        return $i;
    }

    public function run(): Result
    {
        if (empty($this->url)) {
            return Result::make()->failed('No URL configured');
        }

        $verifyTls = $this->verifyTls;
        if ($verifyTls === null) {
            $parts = @parse_url($this->url) ?: [];
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            // In Docker/local dev we often use a self-signed cert for localhost.
            // Avoid failing the health check purely due to TLS verification for localhost HTTPS.
            $verifyTls = ! ($scheme === 'https' && in_array($host, ['localhost', '127.0.0.1'], true));
        }

        $start = microtime(true);
        try {
            $resp = Http::withHeaders($this->headers)
                ->timeout($this->timeout)
                ->withOptions(['http_errors' => false, 'verify' => $verifyTls])
                ->get($this->url);
        } catch (\Throwable $e) {
            return Result::make()->failed('HTTP failed: '.$e->getMessage());
        }

        $ms = (microtime(true) - $start) * 1000;
        $code = $resp->status();

        $res = Result::make()
            ->meta([
                'elapsed_ms' => round($ms, 2),
                'status_code' => $code,
                'url' => $this->url,
            ])
            ->shortSummary($code.' • '.round($ms, 1).' ms');

        if ($code >= 500) {
            return $res->failed('HTTP '.$code);
        }
        if ($code >= 400) {
            return $res->warning('HTTP '.$code);
        }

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

    public function timeout(float $seconds): static
    {
        $this->timeout = $seconds;

        return $this;
    }

    public function withHeaders(array $headers): static
    {
        $this->headers = $headers;

        return $this;
    }

    public function verifyTls(?bool $verify = true): static
    {
        $this->verifyTls = $verify;

        return $this;
    }
}
