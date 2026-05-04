<?php

namespace App\Support;

/**
 * A helper class that stops profiling when it goes out of scope (destructed).
 */
class ScopeProfiler
{
    protected string $key;

    protected string $message;

    public function __construct(string $key, string $message = '')
    {
        $this->key = $key;
        $this->message = $message;
        PerformanceProfiler::start($key);
    }

    public function __destruct()
    {
        PerformanceProfiler::log($this->key, $this->message);
    }
}
