<?php

namespace App\Http\Listeners\System;

//use App\Models\Tenant\Back\BatchLog;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\JobRetryRequested;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class QueueToBatchLogSubscriber
{
    protected function systemUserId(): int
    {
        return (int) config('app.system_user_id', 1);
    }

    /**
     * Find existing row for this job (prefer UUID; fallback to jobId/data_id).
     * If none exists, return a NEW (unsaved) BatchLog prefilled for creation.
     */
    protected function findOrInitQueueLog(?string $uuid, ?string $jobKey): BatchLog
    {
        // 1) UUID match (best)
        if ($uuid) {
            // $row = BatchLog::query()
            //     ->where('log_type', 'queue')
            //     ->where('message', 'like', "%uuid={$uuid}%")
            //     ->orderByDesc('log_id')
            //     ->first();
            // if ($row) {
            //     return $row;
            // }
        }

        // 2) job_key match (works for Redis + Database)
        if ($jobKey) {
            // $row = BatchLog::query()->where('log_type', 'queue')->where('job_key', $jobKey)->orderByDesc('log_id')->first();
            // if ($row) {
            //     return $row;
            // }
        }

        // 3) numeric jobId fallback (database)
        if ($jobKey && ctype_digit($jobKey)) {
            // $row = BatchLog::query()
            //     ->where('log_type', 'queue')
            //     ->where('data_id', (int) $jobKey)
            //     ->orderByDesc('log_id')
            //     ->first();
            // if ($row) {
            //     return $row;
            // }
        }

        // 4) init new
        // $log = new BatchLog;
        // $log->log_type = 'queue';
        // $log->target_table = 'jobs';
        // $log->mark_flag = BatchLog::STATUS_UNMARKED;
        // $log->del_flag = BatchLog::STATUS_ACTIVE;

        // if ($jobKey) {
        //     $log->job_key = $jobKey;
        //     if (ctype_digit($jobKey)) {
        //         $log->data_id = (int) $jobKey;
        //     }
        // }

        //return $log;
        return null;
    }

    /**
     * Write or update the single-row lifecycle entry.
     * We keep the message compact but overwrite it with the latest status.
     */
    protected function upsertLifecycle(
        string $status,
        ?string $name,
        ?string $queue,
        ?string $jobKey,
        ?string $uuid,
        ?string $extra = null,
    ): void {
        $message = sprintf(
            '[%s] %s | queue=%s | jobId=%s | uuid=%s%s',
            strtoupper($status),
            $name ?: 'N/A',
            $queue ?: 'default',
            $jobKey ?: '-',
            $uuid ?: '-',
            $extra ? ' | '.$extra : '',
        );

        $userId = Auth::id() ?? $this->systemUserId();

        try {
            $log = $this->findOrInitQueueLog($uuid, $jobKey);

            $log->message = $message;
            $log->user_id = $userId;

            // persist job_key always
            if ($jobKey && ! $log->job_key) {
                $log->job_key = $jobKey;
            }

            // persist numeric id if possible
            if ($jobKey && ctype_digit($jobKey) && ! $log->data_id) {
                $log->data_id = (int) $jobKey;
            }

            $log->save();
        } catch (Throwable $e) {
            Log::warning('batch_log upsert failed', [
                'status' => $status,
                'jobKey' => $jobKey,
                'uuid' => $uuid,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** JobQueued: event->job is the real job object (no payload wrapper) */
    public function onQueued(JobQueued $event): void
    {
        try {
            $name = is_object($event->job) ? get_class($event->job) : (string) $event->job;
            $queue = $event->queue ?? null;

            // Best effort UUID extraction for queued event
            $uuid = null;

            // If event provides payload (varies by version/driver)
            if (property_exists($event, 'payload') && is_array($event->payload)) {
                $uuid = $event->payload['uuid'] ?? null;
                $name = $event->payload['displayName'] ?? $name;
            }

            // If your job class has uuid() (rare)
            if (! $uuid && is_object($event->job) && method_exists($event->job, 'uuid')) {
                $uuid = $event->job->uuid();
            }

            $id = is_numeric($event->id ?? null) ? (int) $event->id : null;

            $this->upsertLifecycle('queued', $name, $queue, $id, $uuid, 'via '.($event->connectionName ?? '-'));
        } catch (Throwable $e) {
            Log::warning('onQueued error', ['error' => $e->getMessage()]);
        }
    }

    /** For Processing/Processed/Failed: $event->job is an Illuminate\Queue\Jobs\Job wrapper */
    protected function unwrap($wrappedJob): array
    {
        $payload = method_exists($wrappedJob, 'payload') ? $wrappedJob->payload() ?? [] : [];

        $uuid = Arr::get($payload, 'uuid');
        $name = Arr::get($payload, 'displayName', Arr::get($payload, 'job', ''));
        $queue = method_exists($wrappedJob, 'getQueue') ? $wrappedJob->getQueue() : null;

        $jobId = method_exists($wrappedJob, 'getJobId') ? $wrappedJob->getJobId() : null; // string for redis

        return [$name, $queue, $jobId, $uuid];
    }

    public function onProcessing(JobProcessing $event): void
    {
        try {
            [$name, $queue, $jobId, $uuid] = $this->unwrap($event->job);
            $this->upsertLifecycle('processing', $name, $queue, $jobId, $uuid);
        } catch (Throwable $e) {
            Log::warning('onProcessing error', ['error' => $e->getMessage()]);
        }
    }

    public function onProcessed(JobProcessed $event): void
    {
        try {
            [$name, $queue, $jobId, $uuid] = $this->unwrap($event->job);
            // If you prefer the label "completed", change the status text here.
            $this->upsertLifecycle('processed', $name, $queue, $jobId, $uuid);
        } catch (Throwable $e) {
            Log::warning('onProcessed error', ['error' => $e->getMessage()]);
        }
    }

    public function onFailed(JobFailed $event): void
    {
        try {
            [$name, $queue, $jobId, $uuid] = $this->unwrap($event->job);
            $extra = 'error='.$event->exception->getMessage();
            $this->upsertLifecycle('failed', $name, $queue, $jobId, $uuid, $extra);
        } catch (Throwable $e) {
            Log::warning('onFailed error', ['error' => $e->getMessage()]);
        }
    }
    // ... keep everything you already have above ...

    public function onAttempted(JobAttempted $e): void
    {
        try {
            [$name, $queue, $jobId, $uuid] = $this->unwrap($e->job);
            // attempts() exists on some job types; safe-guard:
            $extra = method_exists($e->job, 'attempts') ? 'attempts='.$e->job->attempts() : null;
            $this->upsertLifecycle('attempted', $name, $queue, $jobId, $uuid, $extra);
        } catch (Throwable $ex) {
            Log::warning('onAttempted error', ['error' => $ex->getMessage()]);
        }
    }

    public function onExceptionOccurred(JobExceptionOccurred $e): void
    {
        try {
            [$name, $queue, $jobId, $uuid] = $this->unwrap($e->job);
            $this->upsertLifecycle('exception', $name, $queue, $jobId, $uuid, 'error='.$e->exception->getMessage());
        } catch (Throwable $ex) {
            Log::warning('onExceptionOccurred error', ['error' => $ex->getMessage()]);
        }
    }

    public function onReleasedAfterException(JobReleasedAfterException $e): void
    {
        try {
            [$name, $queue, $jobId, $uuid] = $this->unwrap($e->job);
            $this->upsertLifecycle('released_after_exception', $name, $queue, $jobId, $uuid);
        } catch (Throwable $ex) {
            Log::warning('onReleasedAfterException error', ['error' => $ex->getMessage()]);
        }
    }

    public function onRetryRequested(JobRetryRequested $e): void
    {
        try {
            // This event may not have a wrapped job; use what we do have
            $name = 'JobRetryRequested';
            $queue = $e->queue ?? null;
            $uuid = $e->uuid ?? null;
            $id = null; // no jobId here
            $extra = 'via='.($e->connectionName ?? '-');
            $this->upsertLifecycle('retry_requested', $name, $queue, $id, $uuid, $extra);
        } catch (Throwable $ex) {
            Log::warning('onRetryRequested error', ['error' => $ex->getMessage()]);
        }
    }

    public function onLooping(Looping $e): void
    {
        try {
            // No job context in this event — record a heartbeat line
            $name = 'WorkerLooping';
            $queue = null;
            $uuid = null;
            $id = null;
            $extra = 'connection='.($e->connectionName ?? '-');
            $this->upsertLifecycle('looping', $name, $queue, $id, $uuid, $extra);
        } catch (Throwable $ex) {
            Log::warning('onLooping error', ['error' => $ex->getMessage()]);
        }
    }

    public function onWorkerStopping(WorkerStopping $e): void
    {
        try {
            // Also no job context — record that the worker is stopping
            $name = 'WorkerStopping';
            $queue = null;
            $uuid = null;
            $id = null;
            $extra = 'status='.($e->status ?? '-');
            $this->upsertLifecycle('worker_stopping', $name, $queue, $id, $uuid, $extra);
        } catch (Throwable $ex) {
            Log::warning('onWorkerStopping error', ['error' => $ex->getMessage()]);
        }
    }

    public function subscribe($events): void
    {
        // $events->listen('*', function ($eventName, array $payload) {
        //   if (!is_string($eventName)) {
        //     $eventName = is_object($eventName) ? get_class($eventName) : (string) $eventName;
        //   }
        //   if (str_starts_with($eventName, 'Illuminate\\Queue\\Events\\')) {
        //     Log::info(' EVENT FIRED', [
        //       'event' => $eventName,
        //       'payload' =>
        //         isset($payload[0]) && is_object($payload[0]) ? get_class($payload[0]) : gettype($payload[0] ?? null),
        //     ]);
        //   }
        // });
        // Core lifecycle
        $events->listen(JobQueued::class, [self::class, 'onQueued']);
        $events->listen(JobProcessing::class, [self::class, 'onProcessing']);
        $events->listen(JobProcessed::class, [self::class, 'onProcessed']);
        $events->listen(JobFailed::class, [self::class, 'onFailed']);

        // (Optional) more visibility around retries/errors/loop
        // $events->listen(JobAttempted::class, [self::class, 'onAttempted']);
        $events->listen(JobExceptionOccurred::class, [self::class, 'onExceptionOccurred']);
        $events->listen(JobReleasedAfterException::class, [self::class, 'onReleasedAfterException']);
        $events->listen(JobRetryRequested::class, [self::class, 'onRetryRequested']);
        // $events->listen(Looping::class, [self::class, 'onLooping']);
        // $events->listen(WorkerStopping::class, [self::class, 'onWorkerStopping']);
    }

    protected function snapshotRuntime(?string $tag = null, ?string $queueOverride = null): void
    {
        try {
            $defaultConn = config('database.default'); // DB default connection name
            $queueDefault = config('queue.default'); // queue.default (connection name)
            $qc = config("queue.connections.$queueDefault") ?? []; // the active queue connection config

            $driver = $qc['driver'] ?? null;
            $connForJobs = $qc['connection'] ?? $queueDefault; // DB conn used by queue driver
            $jobsTable = $qc['table'] ?? 'jobs';
            $queueName = $queueOverride ?: $qc['queue'] ?? 'default';

            $meta = [
                'tag' => $tag,
                'db.default' => $defaultConn,
                'queue.default' => $queueDefault,
                'queue.driver' => $driver,
                'jobs.conn' => $connForJobs,
                'jobs.table' => $jobsTable,
                'queue.name' => $queueName,
            ];

            // If it's the database driver, introspect counts on that connection/table
            if ($driver === 'database') {
                $pending = \DB::connection($connForJobs)
                    ->table($jobsTable)
                    ->where('queue', $queueName)
                    ->whereNull('reserved_at')
                    ->count();
                $reserved = \DB::connection($connForJobs)
                    ->table($jobsTable)
                    ->where('queue', $queueName)
                    ->whereNotNull('reserved_at')
                    ->count();

                $meta['counts'] = ['pending' => $pending, 'reserved' => $reserved];

                // peek a few IDs just to confirm we’re on the same table/queue
                $peek = \DB::connection($connForJobs)
                    ->table($jobsTable)
                    ->where('queue', $queueName)
                    ->orderByDesc('id')
                    ->limit(5)
                    ->pluck('id');
                $meta['peek_ids'] = $peek;
            }

            \Log::info(' Queue runtime snapshot', $meta);
        } catch (Throwable $ex) {
            \Log::warning('snapshotRuntime failed', ['error' => $ex->getMessage()]);
        }
    }

    protected function findFailedJobIdByUuid(?string $uuid): ?int
    {
        if (! $uuid) {
            return null;
        }

        try {
            // IMPORTANT: uses the currently active tenant DB connection
            // (because you configured queue.failed.database per tenant)
            $failedDb = config('queue.failed.database');
            $table = config('queue.failed.table', 'failed_jobs');

            $row = \DB::connection($failedDb)
                ->table($table)
                ->select('id')
                ->where('uuid', $uuid) // works for database-uuids driver
                ->orderByDesc('id')
                ->first();

            return $row?->id ? (int) $row->id : null;
        } catch (Throwable $e) {
            Log::warning('failed_jobs lookup failed', [
                'uuid' => $uuid,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
