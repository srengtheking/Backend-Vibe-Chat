<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

class NotificationCreated implements ShouldBroadcast
{
    public function __construct(private int $recipient, public string $eventId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->recipient)];
    }
}
