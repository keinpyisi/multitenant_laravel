<?php

namespace App\Http\Jobs\System;

use App\Http\Support\TenantRuntimeBootstrapper;
use Error;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\Interruptible;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base class for tenant-aware queued jobs with hardened error handling.
 *
 * Features:
 *  - Tenant bootstrap (DB/log/etc.)
 *  - Catch-all for runtime Throwable|Error
 *  - OOM/fatal crash guard via shutdown handler + memory reserve
 *  - Optional signal handlers (SIGTERM/SIGINT) to log & release
 *  - Retry (release) until tries exhausted, then fail()
 */
abstract class TenantBaseJob implements ShouldQueue, Interruptible
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Configure predictable retries for tests; worker --tries takes precedence if set */
    public int $tries = 3;

    public string $tenant;

    public ?int $tenantId = null;

    public ?string $schema = null;

    /** Reserved memory so shutdown handler can still log on OOM/fatals */
    protected static ?string $crashReserve = null;

    /** Ensure crash guard registered once per process */
    protected static bool $crashGuardBooted = false;

    public function __construct(string $tenant, ?int $tenantId = null, ?string $schema = null)
    {
        $this->tenant = $tenant;
        $this->tenantId = $tenantId;
        $this->schema = $schema;
        // Use env-configured backend unless caller overrides at dispatch time
        $this->connection ??= env('QUEUE_CONNECTION', config('queue.default'));
    }

    /**
     * Boot tenant-specific context (log, DB, etc.). Fail fast if bootstrap fails.
     */
    protected function initializeTenant(): void
    {
        $payload = $this->payloadForLog();
        // Log::info('BASE: ', $payload);
        try {
            TenantRuntimeBootstrapper::boot($this->tenant, $this->tenantId, $this->schema, $payload);
        } catch (Throwable $e) {
            Log::critical(' Tenant bootstrap failed.', [
                'tenant' => $this->tenant,
                'error' => $e->getMessage(),
            ]);
            throw $e; // do not proceed without a valid tenant context
        }
    }

    /**
     * Global crash guard: reserve memory and register a shutdown handler
     * to log/mark crashes like OOM/fatals. (Parse errors still cannot be caught.)
     */
    protected static function bootCrashGuard(): void
    {
        if (self::$crashGuardBooted) {
            return;
        }
        self::$crashGuardBooted = true;

        // Reserve ~1MB so shutdown handler has breathing room to log.
        self::$crashReserve = str_repeat('R', 1024 * 1024);

        register_shutdown_function(function () {
            // Free reserve first so we can allocate a bit in the handler.
            self::$crashReserve = null;

            $e = error_get_last();
            if (! $e) {
                return;
            }

            // Fatal types typically seen on OOM/uncaught fatals.
            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

            if (isset($e['type']) && in_array($e['type'], $fatalTypes, true)) {
                // Keep this log lightweight; avoid heavy string ops.
                Log::critical(' Job crashed (shutdown handler)', [
                    'type' => $e['type'],
                    'msg' => $e['message'] ?? '',
                    'file' => $e['file'] ?? '',
                    'line' => $e['line'] ?? 0,
                ]);

                // Optional: push a marker somewhere (Redis/DB) for external requeue/alert daemons.
                // Example:
                // try {
                //   \Redis::lpush('job_crashes', json_encode([
                //     'ts'   => time(),
                //     'type' => $e['type'],
                //     'msg'  => $e['message'] ?? '',
                //     'file' => $e['file'] ?? '',
                //     'line' => $e['line'] ?? 0,
                //   ]));
                // } catch (\Throwable $__) {}
            }
        });
    }



    /**
     * Collect a JSON-safe snapshot of child-declared properties (constructor state).
     * No child code changes required.
     */
    protected function payloadForLog(): array
    {
        $ro = new \ReflectionObject($this);
        $out = [];

        foreach ($ro->getProperties() as $prop) {
            // Skip static props
            if ($prop->isStatic()) {
                continue;
            }

            // Only include properties NOT declared on this base class
            $decl = $prop->getDeclaringClass()->getName();
            if ($decl === self::class) {
                continue;
            }

            // Skip known queue internals commonly injected via traits
            $name = $prop->getName();
            if (in_array($name, ['job', 'connection', 'queue', 'middleware'])) {
                continue;
            }

            // Read even if protected/private
            $prop->setAccessible(true);
            try {
                $val = $prop->getValue($this);
            } catch (Throwable $__) {
                $val = '[unreadable]';
            }

            $out[$name] = $this->normalizeForJson($val, 0);
        }

        // Also include tenant context (useful in aggregated logs)
        $out['_tenant'] = $this->tenant ?? null;
        $out['_tenantId'] = $this->tenantId ?? null;
        $out['_schema'] = $this->schema ?? null;

        return $out;
    }

    /**
     * Normalize mixed data into JSON-safe, size-limited structures.
     */
    protected function normalizeForJson(mixed $value, int $depth = 0): mixed
    {
        $MAX_DEPTH = 3;
        $MAX_STR = 500;

        if ($depth >= $MAX_DEPTH) {
            return '[…]';
        }

        if (is_null($value) || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value)) {
            return mb_strlen($value) > $MAX_STR ? mb_substr($value, 0, $MAX_STR).'…' : $value;
        }

        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->normalizeForJson($v, $depth + 1);
            }

            return $out;
        }

        if (is_object($value)) {
            // Helpful summaries for common heavy objects
            if ($value instanceof Mailable) {
                $subject = null;
                if (property_exists($value, 'subject')) {
                    $subject = $value->subject;
                } elseif (method_exists($value, 'subject')) {
                    try {
                        $subject = $value->subject();
                    } catch (Throwable $__) {
                    }
                }

                return array_filter([
                    '__class' => get_class($value),
                    'subject' => $this->normalizeForJson($subject, $depth + 1),
                ]);
            }

            // Eloquent Models / Collections tend to be heavy; summarize
            if ($value instanceof Model) {
                return [
                    '__class' => get_class($value),
                    'id' => method_exists($value, 'getKey') ? $value->getKey() : null,
                    'table' => method_exists($value, 'getTable') ? $value->getTable() : null,
                ];
            }
            if ($value instanceof Collection) {
                return [
                    '__class' => get_class($value),
                    'count' => $value->count(),
                ];
            }

            // Fallback: class name only
            return ['__class' => get_class($value)];
        }

        // resources/closures/unknown
        return '[unserializable]';
    }

    /**
     * Main entrypoint – wraps run() with lifecycle logging & hardened error handling.
     */
    public function handle(): void
    {
        // Global crash guard (OOM/fatal logging)
        self::bootCrashGuard();

        // Tenant setup
        $this->initializeTenant();

        $payload = ($this->job && method_exists($this->job, 'payload')) ? $this->job->payload() ?? [] : [];
        $uuid = $payload['uuid'] ?? ($this->job?->uuid() ?? null);
        $jobName = class_basename(static::class);
        $attempt = method_exists($this, 'attempts') ? $this->attempts() : 1;
        $queueName = $this->job?->getQueue() ?? 'default';

        Log::info(' Queue Job Started', [
            'tenant' => $this->tenant,
            'job' => $jobName,
            'uuid' => $uuid,
            'attempt' => $attempt,
            'connection' => $this->job?->getConnectionName() ?? ($this->connection ?? env('QUEUE_CONNECTION', config('queue.default'))),
            'queue' => $queueName,
            'payload' => $this->payloadForLog(), // 👈 auto snapshot
        ]);

        try {
            $this->run();

            Log::info(' Queue Job Completed', [
                'tenant' => $this->tenant,
                'job' => $jobName,
                'uuid' => $uuid,
                'attempt' => $attempt,
            ]);
        } catch (Throwable|Error $e) {
            $this->handleAnyError($e, $jobName, $uuid, $attempt, $queueName);
        }
    }

    /**
     * Catch-all handler for both Error and Exception.
     * Retries (release) while attempts < tries; otherwise fail().
     */
    protected function handleAnyError(
        Throwable|Error $e,
        string $jobName,
        ?string $uuid,
        int $attempt,
        string $queueName,
    ): void {
        Log::critical(' Queue Job Exception', [
            'tenant' => $this->tenant,
            'job' => $jobName,
            'uuid' => $uuid,
            'attempt' => $attempt,
            'connection' => config('queue.default'),
            'queue' => $queueName,
            'type' => get_class($e),
            'error' => $e->getMessage(),
            'trace' => substr($e->getTraceAsString(), 0, 1000),
            'payload' => $this->payloadForLog(),
        ]);

        // Decide retry vs fail
        $maxTries = (int) ($this->tries ?? 0);
        $canRetry = $maxTries === 0 ? true : $attempt < $maxTries;

        if ($canRetry && method_exists($this, 'release')) {
            // releasing triggers JobReleasedAfterException / JobRetryRequested events (when listeners are wired)
            $this->release(2);

            Log::warning(' Job released for retry', [
                'tenant' => $this->tenant,
                'job' => $jobName,
                'uuid' => $uuid,
                'attempt' => $attempt,
                'nextAttempt' => $attempt + 1,
            ]);

            return; // do not rethrow; worker will re-queue it
        }

        // No more retries → mark failed (emits JobFailed)
        if (method_exists($this, 'fail')) {
            if (! app()->hasDebugModeEnabled() && $this->backlogEnabled()) {
                $summary = "💥システムからのお知らせ： ジョブ失敗: {$jobName} (テナント: {$this->tenant})";
                $description = implode("\n\n", [
                    '**登録ユーザー名はシステムからの責任者判断でしています。**',
                    "**キュー名:** {$queueName}",
                    "**UUID:** {$uuid}",
                    "**試行回数:** {$attempt}",
                    '**例外クラス:** '.get_class($e),
                    "**エラーメッセージ:** {$e->getMessage()}",
                    '**スタックトレース (最初の500文字):**',
                    "```\n".substr($e->getTraceAsString(), 0, 500)."\n```",
                ]);
                Log::error($description);
            }
            $this->fail($e);
        }
        // Do NOT rethrow after fail(): prevents double-reporting
    }

    /**
     * Child classes implement job logic here.
     * Throw to indicate failure; base will handle retries/final fail.
     */
    abstract protected function run(): void;

    /**
     * Handle worker signals (SIGTERM) by running the job's logic synchronously.
     */
    public function interrupted(int $signal): void
    {
        Log::warning('Job interrupted, running handle not as a job', [
            'job' => class_basename(static::class),
            'signal' => $signal,
            'tenant' => $this->tenant ?? null,
        ]);

        $this->handle();
    }
}
