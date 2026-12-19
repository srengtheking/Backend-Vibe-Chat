<?php

namespace App\Policies;

use App\Models\Guest;
use App\Models\Post;

class PostPolicy
{
    public function update(Guest $guest, Post $item): bool
    {
        return $guest->id === $item->guest_id || $guest->is_admin;
    }

    public function delete(Guest $guest, Post $item): bool
    {
        return $guest->id === $item->guest_id || $guest->is_admin;
    }
}
