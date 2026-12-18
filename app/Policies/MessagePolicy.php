<?php

namespace App\Policies;

use App\Models\ChatMessage;
use App\Models\Guest;
use App\Repositories\GroupChatRepositoryInterface;

class MessagePolicy
{
    /**
     * Only the message author can edit their own message.
     */
    public function update(Guest $guest, ChatMessage $message): bool
    {
        return (int) $guest->id === (int) $message->guest_id;
    }

    /**
     * Only the message author can delete their own message.
     */
    public function delete(Guest $guest, ChatMessage $message): bool
    {
        return (int) $guest->id === (int) $message->guest_id;
    }

    /**
     * Any authenticated member of the room (or global chat) can pin/unpin a message.
     */
    public function pin(Guest $guest, ChatMessage $message): bool
    {
        if (!$message->group_chat_id) {
            return true;
        }

        return app(GroupChatRepositoryInterface::class)
            ->isMember((int) $message->group_chat_id, (int) $guest->id);
    }
}
