<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $messageId;
    public ?int $groupChatId;

    public function __construct(int $messageId, ?int $groupChatId = null)
    {
        $this->messageId = $messageId;
        $this->groupChatId = $groupChatId;
    }

    public function broadcastOn(): array
    {
        if ($this->groupChatId) {
            return [new PresenceChannel('group-chat.' . $this->groupChatId)];
        }

        return [new PresenceChannel('chat')];
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->messageId,
            'group_chat_id' => $this->groupChatId,
        ];
    }
}
