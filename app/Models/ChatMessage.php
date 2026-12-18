<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'client_id',
        'guest_id',
        'group_chat_id',
        'reply_to_id',
        'content',
        'media_path',
        'media_type',
        'pinned_at',
        'edited_at',
    ];

    protected $casts = [
        'pinned_at' => 'datetime',
        'edited_at' => 'datetime',
    ];

    public function guest()
    {
        return $this->belongsTo(Guest::class);
    }

    public function groupChat()
    {
        return $this->belongsTo(GroupChat::class);
    }

    public function replyTo()
    {
        return $this->belongsTo(ChatMessage::class, 'reply_to_id')
            ->withTrashed()
            ->with('guest');
    }
}
