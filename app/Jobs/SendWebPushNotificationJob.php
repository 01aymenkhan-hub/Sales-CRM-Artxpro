<?php

namespace App\Jobs;

use App\Models\CrmNotification;
use App\Services\WebPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendWebPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 20;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function __construct(public int $notificationId)
    {
    }

    public function handle(WebPushService $webPushService): void
    {
        $notification = CrmNotification::with(['user', 'actor'])->find($this->notificationId);
        if (!$notification || !$notification->user) {
            return;
        }

        $webPushService->sendNotificationToUser($notification);
    }
}
