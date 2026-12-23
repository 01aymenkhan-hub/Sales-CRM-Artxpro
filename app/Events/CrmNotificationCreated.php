<?php

namespace App\Events;

use App\Models\CrmNotification;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CrmNotificationCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public CrmNotification $notification)
    {
    }

    /**
     * Private per-user broadcast channel (strictly scoped to recipient user ID)
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.' . $this->notification->user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'crm.notification.created';
    }

    public function broadcastWith(): array
    {
        return [
            'notification' => $this->notification->toFrontendPayload(),
            'unread_count' => $this->notification->user?->unreadNotificationsCount() ?? 0,
        ];
    }
}
