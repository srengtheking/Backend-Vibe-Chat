<?php

namespace App\Policies;

use App\Models\ChatMessage;
use App\Models\DirectMessage;
use App\Models\Guest;
use App\Repositories\GroupChatRepositoryInterface;

class MessagePolicy
{
    /**
     * Only the message author can edit their own message.
     */
    public function update(Guest $guest, ChatMessage|DirectMessage $message): bool
    {
        return (int) $guest->id === (int) ($message->guest_id ?? $message->sender_id);
    }

    /**
     * Only the message author can delete their own message.
     */
    public function delete(Guest $guest, ChatMessage|DirectMessage $message): bool
    {
        return (int) $guest->id === (int) ($message->guest_id ?? $message->sender_id);
    }

    /**
     * Any authenticated member of the room (or global chat) can pin/unpin a message.
     */
    public function pin(Guest $guest, ChatMessage|DirectMessage $message): bool
    {
        if ($message instanceof DirectMessage) {
            return in_array($guest->id, [$message->sender_id, $message->receiver_id], true);
        }
        if (! $message->group_chat_id) {
            return true;
        }

        return app(GroupChatRepositoryInterface::class)
            ->isMember((int) $message->group_chat_id, (int) $guest->id);
    }
}
