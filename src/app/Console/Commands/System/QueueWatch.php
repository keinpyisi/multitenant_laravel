<?php

namespace App\Console\Commands\System;

use App\Models\Base\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Spawns and supervises one queue worker per tenant by launching the child
 * command `tenants:queue-one` (which configures the tenant connection inside
 * the child process). This command itself never switches DB connections to
 * avoid conflicts with AllTenant's lifecycle.
 */
class QueueWatch extends AllTenant
{
    // IMPORTANT: Do NOT use DBTraits here. Parent must not change/purge connections.

    protected $signature =
        'tenants:queue-supervisor'.
        self::TENANT_OPTIONS.
        ' {--queue=default : Queue name}'.
        ' {--rotate=3600 : Restart each tenant worker every N seconds (default 1h)}'.
        ' {--refresh=60 : Health/rotation check interval in seconds}'.
        ' {--sleep=3 : Sleep seconds when idle (child)'.
        '} {--tries=3 : Max job attempts (child)'.
        '} {--backoff=5 : Backoff seconds (child)'.
        '} {--memory=256 : Memory limit in MB (child)'.
        '} {--timeout=120 : Job timeout seconds (child)'.
        '} {--connection= : Force DB driver for child (pgsql|mysql)}'.
        ' {--dry : Dry run; don’t spawn processes}';

    protected $description = 'Starts and monitors one queue:work process per tenant, restarts failed ones, and rotates hourly.';

    /** @var array<string,array{process:Process,started_at:CarbonImmutable}> */
    protected array $workers = [];

    protected bool $running = true;

    /** AllTenant hook before iterating tenants. */
    protected function beforeAll($tenants): void
    {
        $this->installSignalHandlers();
        $this->info(' Tenant queue supervisor starting…');
    }

    /** AllTenant hook after iterating tenants once (all workers spawned). */
    protected function afterAll($tenants): void
    {
        // Enter monitor loop once, then cleanly stop on signal.
        $this->monitorWorkers((int) $this->option('refresh'), (int) $this->option('rotate'), (bool) $this->option('dry'));

        $this->shutdownAll();
        $this->info(' Supervisor stopped.');
    }

    /** Spawn a worker for a single tenant (no DB switching here). */
    protected function handleTenant($tenant): void
    {
        $db = $tenant->database;
        $queue = (string) $this->option('queue');
        $dry = (bool) $this->option('dry');
        $sleep = (int) $this->option('sleep');
        $tries = (int) $this->option('tries');
        $backoff = (int) $this->option('backoff');
        $memory = (int) $this->option('memory');
        $timeout = (int) $this->option('timeout');
        $forcedConn = $this->option('connection') ?: null;

        if (isset($this->workers[$db])) {
            // Already running for this tenant.
            return;
        }

        try {
            // Child process configures tenant context itself via tenants:queue-one
            $cmd = sprintf(
                '%s artisan tenants:queue-one %s --queue=%s --sleep=%d --tries=%d --backoff=%d --memory=%d --timeout=%d%s',
                PHP_BINARY,
                escapeshellarg($db),
                escapeshellarg($queue),
                $sleep,
                $tries,
                $backoff,
                $memory,
                $timeout,
                $forcedConn ? ' --connection='.escapeshellarg($forcedConn) : '',
            );

            if ($dry) {
                $this->line("[DRY] Would start worker for tenant {$db}: {$cmd}");

                return;
            }

            $process = Process::fromShellCommandline($cmd, base_path());
            $process->setTimeout(null);
            $process->setIdleTimeout(null);
            $process->start();

            $this->workers[$db] = [
                'process' => $process,
                'started_at' => CarbonImmutable::now(),
            ];

            $this->info("▶ Started worker for tenant [{$db}]");
        } catch (Throwable $e) {
            $this->error(" Failed to start worker for [{$db}]: {$e->getMessage()}");
            Log::error('tenant.queue.supervisor.start-failed', [
                'tenant' => $db,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Main supervision loop: rotate and restart as needed. */
    protected function monitorWorkers(int $refresh, int $rotate, bool $dry): void
    {
        $refresh = max(5, $refresh);
        $rotate = max(60, $rotate);

        while ($this->running) {
            $now = CarbonImmutable::now();

            foreach ($this->workers as $db => $meta) {
                /** @var Process $p */
                $p = $meta['process'];
                $age = $meta['started_at']->diffInSeconds($now);

                if (! $p->isRunning()) {
                    $exit = $p->getExitCode();
                    $this->warn(" Worker for [{$db}] exited (code {$exit}); restarting…");
                    Log::warning('tenant.queue.worker.exited', ['tenant' => $db, 'exit' => $exit]);
                    $this->restartWorker($db, $dry);

                    continue;
                }

                if ($age >= $rotate) {
                    $this->info("↻ Rotating worker for [{$db}] (age={$age}s)");
                    $this->restartWorker($db, $dry);

                    continue;
                }

                // Optional: stream incremental output to this console
                $out = $p->getIncrementalOutput();
                $err = $p->getIncrementalErrorOutput();
                if ($out !== '') {
                    $this->output->write("[{$db}] {$out}");
                }
                if ($err !== '') {
                    $this->output->write("[{$db} ERR] {$err}");
                }
            }

            sleep($refresh);
        }
    }

    /** Stop and recreate a worker for a tenant. */
    protected function restartWorker(string $db, bool $dry): void
    {
        $meta = $this->workers[$db] ?? null;
        if (! $meta) {
            return;
        }

        /** @var Process $p */
        $p = $meta['process'];
        if ($p->isRunning()) {
            $p->stop(5, SIGTERM);
            if ($p->isRunning()) {
                $p->stop(2, SIGKILL);
            }
        }

        unset($this->workers[$db]);

        // Recreate worker using current options
        $this->handleTenant((object) ['database' => $db]);
    }

    /** Install signal handlers for graceful shutdown. */
    protected function installSignalHandlers(): void
    {
        if (! function_exists('pcntl_signal')) {
            return;
        }
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, fn () => ($this->running = false));
        pcntl_signal(SIGINT, fn () => ($this->running = false));
    }

    /** Stop all child workers. */
    protected function shutdownAll(): void
    {
        foreach ($this->workers as $db => $meta) {
            /** @var Process $p */
            $p = $meta['process'];
            $this->line("Stopping worker for {$db}…");
            $p->stop(5, SIGTERM);
            $p->wait();
        }
        $this->workers = [];
    }

    /**
     * Override to NO-OP so AllTenant doesn’t attempt to write per-tenant logs
     * (which would require an active tenant DB connection in the parent).
     */
    protected function writeBatchLog(Tenant $tenant, string $message): void
    {
        // no-op for a long-running supervisor command
    }
}
