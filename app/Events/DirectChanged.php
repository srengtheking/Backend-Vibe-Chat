<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;

class DirectChanged extends FeedEvent
{
    public function __construct(int $id, public int $sender, public int $receiver)
    {
        parent::__construct($id);
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->sender), new PrivateChannel('user.'.$this->receiver)];
    }
}
