<?php

namespace App\Http\Jobs\System;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\Interruptible;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

class ReportFailedJobToBacklog implements ShouldQueue, Interruptible
{
    use Dispatchable, Queueable;

    public string $tenant;

    public string $jobName;

    public ?string $uuid;

    public int $attempt;

    public string $queueName;

    public string $errorMessage;

    public string $errorTrace;

    public function __construct(
        string $tenant,
        string $jobName,
        ?string $uuid,
        int $attempt,
        string $queueName,
        string $errorMessage,
        string $errorTrace,
    ) {
        $this->tenant = $tenant;
        $this->jobName = $jobName;
        $this->uuid = $uuid;
        $this->attempt = $attempt;
        $this->queueName = $queueName;
        $this->errorMessage = $errorMessage;
        $this->errorTrace = $errorTrace;
    }

    public function handle(): void
    {
        $summary = "💥 Job Failed: {$this->jobName} (tenant: {$this->tenant})";

        $description = implode("\n\n", [
            "**Queue:** {$this->queueName}",
            "**UUID:** {$this->uuid}",
            "**Attempt:** {$this->attempt}",
            "**Error:** {$this->errorMessage}",
            '**Trace (first 500 chars):**',
            "```\n".substr($this->errorTrace, 0, 500)."\n```",
        ]);
        Log::critical('Queue Error', [
            'summary' => $summary,
            'description' => $description,
            'issueTypeName' => config('services.backlog.issue_type', 'バグ'),
            'priorityName' => config('services.backlog.priority_failure', '緊急'),
            'categoryNames' => ['Queue Failures'],
            'confirmed' => false,
        ]);
    }

    public function interrupted(int $signal): void
    {
        Log::warning('Job interrupted, running handle not as a job', [
            'job' => static::class,
            'signal' => $signal,
            'tenant' => $this->tenant ?? null,
        ]);

        $this->handle();
    }
}
