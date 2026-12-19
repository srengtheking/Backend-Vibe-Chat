<?php

namespace App\Jobs;

use App\Models\ChatMessage;
use App\Notifications\Activity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyGroup implements ShouldQueue
{
    use Queueable;

    public function __construct(private int $id) {}

    public function handle(): void
    {
        $message = ChatMessage::with('guest', 'groupChat')->find($this->id);
        if (! $message?->groupChat || ! $message->guest) {
            return;
        }
        foreach ($message->groupChat->members()->lazyById(100, 'guests.id', 'id') as $member) {
            Activity::send($message->guest, $member, 'messages', 'sent a group message', '/chat?room='.$message->group_chat_id);
        }
    }
}
