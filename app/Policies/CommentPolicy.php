<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Guest;

class CommentPolicy
{
    public function update(Guest $guest, Comment $item): bool
    {
        return $guest->id === $item->guest_id;
    }

    public function delete(Guest $guest, Comment $item): bool
    {
        return $guest->id === $item->guest_id || $guest->is_admin;
    }
}
