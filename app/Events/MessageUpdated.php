<?php

namespace App\Events;

use App\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public ChatMessage $message;

    public function __construct(ChatMessage $message)
    {
        $this->message = $message;
    }

    public function broadcastOn(): array
    {
        if ($this->message->group_chat_id) {
            return [new PresenceChannel('group-chat.' . $this->message->group_chat_id)];
        }

        return [new PresenceChannel('chat')];
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'group_chat_id' => $this->message->group_chat_id,
            'content' => $this->message->content,
            'edited_at' => $this->message->edited_at?->toIso8601String(),
        ];
    }
}
