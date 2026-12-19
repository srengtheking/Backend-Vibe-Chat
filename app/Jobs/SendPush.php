<?php

namespace App\Jobs;

use App\Models\Guest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class SendPush implements ShouldQueue
{
    use Queueable;

    public function __construct(private int $guest, private string $id) {}

    public function handle(): void
    {
        $user = Guest::find($this->guest);
        $data = $user?->unreadNotifications()->find($this->id)?->data;
        if (! $data || ! $user->enabled($data['type']) || ! config('services.vapid.privateKey')) {
            return;
        }
        $rows = DB::table('push_subscriptions')->where('guest_id', $user->id)->where(fn ($q) => $q->whereNull('visible_until')->orWhere('visible_until', '<', now()))->get();
        foreach ($rows as $row) {
            try {
                $push = app(WebPush::class);
                $sub = Subscription::create(json_decode($row->subscription, true) + ['contentEncoding' => 'aes128gcm']);
                $result = $push->sendOneNotification($sub, json_encode(\Arr::only($data, ['title', 'body', 'icon', 'url', 'tag'])));
                if (in_array($result->getResponse()?->getStatusCode(), [410, 404])) {
                    DB::table('push_subscriptions')->where('id', $row->id)->delete();
                } elseif (! $result->isSuccess()) {
                    \Log::warning('Push rejected', ['subscription' => $row->id]);
                }
            } catch (\Throwable $e) {
                \Log::warning('Push failed', ['subscription' => $row->id, 'error' => get_class($e)]);
            }
        }
    }
}
