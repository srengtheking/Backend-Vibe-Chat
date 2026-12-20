<?php

namespace App\Notifications;

use App\Events\NotificationCreated;
use App\Jobs\SendPush;
use App\Models\Guest;
use Illuminate\Notifications\Notification;

class Activity extends Notification
{
    public function __construct(public array $payload) {}

    public function via($user)
    {
        return ['database'];
    }

    public function toArray($user)
    {
        return $this->payload;
    }

    public static function send(Guest $actor, ?Guest $recipient, string $type, string $verb, string $url, bool $anonymous = false)
    {
        if (! $recipient || $actor->is($recipient) || ! $recipient->enabled($type)) {
            return;
        }
        $name = $anonymous ? 'Someone' : (trim(preg_replace('/[\p{Extended_Pictographic}\p{Regional_Indicator}\x{FE0F}\x{200D}]/u', '', $actor->nickname)) ?: 'Someone');
        $notice = new self(['type' => $type, 'title' => 'VibeChat', 'body' => "$name $verb", 'avatar' => $anonymous ? null : $actor->avatar_url, 'name' => $name, 'url' => $url, 'icon' => '/icon-192.png', 'tag' => $type.'-'.$url]);
        $notice->id = (string) \Str::uuid();
        $recipient->notify($notice);
        rescue(fn () => event(new NotificationCreated($recipient->id, $notice->id)));
        SendPush::dispatch($recipient->id, $notice->id);
    }

    public static function mentions(Guest $actor, $post, ?string $text, bool $anonymous = false)
    {
        preg_match_all('/(?<!\w)@([a-zA-Z0-9_]{1,20})\b/', $text ?? '', $matches);
        foreach (Guest::whereIn('username', $matches[1])->limit(10)->get() as $user) {
            self::send($actor, $user, 'mentions', 'mentioned you', "/posts/$post", $anonymous);
        }
    }
}
