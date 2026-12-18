<?php

namespace App\Events;

use App\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatMessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public ChatMessage $message;

    /**
     * Create a new event instance.
     */
    public function __construct(ChatMessage $message)
    {
        $this->message = $message;
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        if ($this->message->group_chat_id) {
            return [
                new PresenceChannel('group-chat.' . $this->message->group_chat_id),
            ];
        }
        return [
            new PresenceChannel('chat'),
        ];
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        $replyToPayload = null;
        if ($this->message->reply_to_id) {
            $parent = $this->message->replyTo;
            if (!$parent || $parent->trashed()) {
                $replyToPayload = [
                    'id' => $this->message->reply_to_id,
                    'deleted' => true,
                    'author' => null,
                    'preview' => 'Message deleted',
                ];
            } else {
                $previewText = $parent->content ?: ($parent->media_type ? ucfirst($parent->media_type) . ' attachment' : '');
                $replyToPayload = [
                    'id' => $parent->id,
                    'deleted' => false,
                    'author' => $parent->guest?->nickname ?? 'User',
                    'preview' => Str::limit($previewText, 80),
                ];
            }
        }

        return [
            'id' => $this->message->id,
            'client_id' => $this->message->client_id,
            'content' => $this->message->content,
            'group_chat_id' => $this->message->group_chat_id,
            'reply_to_id' => $this->message->reply_to_id,
            'reply_to' => $replyToPayload,
            'media_url' => $this->message->media_path ? Storage::disk(config('filesystems.media'))->url($this->message->media_path) : null,
            'media_type' => $this->message->media_type,
            'pinned_at' => $this->message->pinned_at?->toIso8601String(),
            'edited_at' => $this->message->edited_at?->toIso8601String(),
            'created_at' => $this->message->created_at->toIso8601String(),
            'guest' => [
                'id' => $this->message->guest->id,
                'nickname' => $this->message->guest->nickname,
                'avatar_url' => $this->message->guest->avatar_url,
                'is_admin' => $this->message->guest->is_admin,
            ],
        ];
    }
}
