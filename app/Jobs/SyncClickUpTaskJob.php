<?php

namespace App\Jobs;

use App\Models\ClickUpTaskSync;
use App\Models\IntegrationLog;
use App\Services\ClickUpService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncClickUpTaskJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 30;

    /**
     * Exponential backoff intervals (seconds) for transient ClickUp API retries
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function __construct(public int $taskSyncId)
    {
    }

    public function handle(ClickUpService $clickUpService): void
    {
        $sync = ClickUpTaskSync::find($this->taskSyncId);
        if (!$sync) {
            return;
        }

        // Idempotency guard: skip if already confirmed synced
        if ($sync->sync_status === 'synced') {
            return;
        }

        $clickUpService->executeSync($sync);
    }

    public function failed(\Throwable $exception): void
    {
        $sync = ClickUpTaskSync::find($this->taskSyncId);
        if ($sync) {
            $sync->update([
                'sync_status' => 'failed',
                'last_error' => 'Exhausted retries: ' . $exception->getMessage(),
            ]);
        }

        IntegrationLog::create([
            'service' => 'clickup',
            'event_name' => 'queue_job_failed',
            'status' => 'failure',
            'payload' => ['task_sync_id' => $this->taskSyncId],
            'error_message' => $exception->getMessage(),
        ]);
    }
}
