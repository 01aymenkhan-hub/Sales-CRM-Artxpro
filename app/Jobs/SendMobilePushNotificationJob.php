<?php

namespace App\Jobs;

use App\Models\CrmNotification;
use App\Services\MobilePushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendMobilePushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    public function __construct(public int $notificationId) {}

    public function handle(MobilePushService $mobilePushService): void
    {
        $notification = CrmNotification::with(['user.role'])->find($this->notificationId);
        if (!$notification) {
            return;
        }

        $result = $mobilePushService->sendNotification($notification);

        if (!empty($result['should_retry']) && $this->attempts() < $this->tries) {
            throw new \RuntimeException('Transient mobile push failure; retrying pending devices.');
        }
    }
}
