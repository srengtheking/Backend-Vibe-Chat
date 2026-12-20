<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class CallSignal implements ShouldBroadcastNow
{
    public function __construct(private int $recipient, private array $signal) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->recipient)];
    }

    public function broadcastWith(): array
    {
        return $this->signal;
    }
}
