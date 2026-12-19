<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Guest extends Authenticatable
{
    use HasApiTokens, HasFactory,\Illuminate\Notifications\Notifiable;

    public const DEFAULTS = ['reactions' => true, 'comments' => true, 'mentions' => true, 'messages' => true, 'mute_all' => false];

    public function enabled($type)
    {
        $prefs = ($this->preferences ?? []) + self::DEFAULTS;

        return ! $prefs['mute_all'] && $prefs[$type];
    }

    protected $fillable = [
        'username',
        'password',
        'guest_token',
        'nickname', 'bio',
        'avatar_url',
        'is_admin',
    ];

    protected $hidden = ['guest_token', 'preferences',
        'password',
    ];

    protected $casts = ['preferences' => 'array',
        'is_admin' => 'boolean',
        'password' => 'hashed',
    ];

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function likes()
    {
        return $this->hasMany(Like::class);
    }

    public function chatMessages()
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function groupChats()
    {
        return $this->hasMany(GroupChat::class, 'creator_id');
    }

    public function joinedGroupChats()
    {
        return $this->belongsToMany(GroupChat::class, 'group_chat_members', 'guest_id', 'group_chat_id')
            ->withTimestamps();
    }
}
