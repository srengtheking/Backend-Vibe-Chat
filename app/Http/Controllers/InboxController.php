<?php

namespace App\Http\Controllers;

use App\Models\Guest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InboxController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['cursor' => 'nullable|string|max:1024']);

        return $r->user()->notifications()->reorder()->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(15, ['id', 'data', 'created_at', 'read_at']);
    }

    public function count(Request $r)
    {
        $result = ['count' => $r->user()->unreadNotifications()->count()];
        if ($r->boolean('sync')) {
            $result['latest_dm'] = \App\Models\DirectMessage::where('receiver_id', $r->user()->id)->max('id');
        }

        return $result;
    }

    public function read(Request $r, string $id)
    {
        $r->user()->notifications()->findOrFail($id)->markAsRead();

        return $this->count($r);
    }

    public function all(Request $r)
    {
        $r->user()->unreadNotifications()->update(['read_at' => now()]);

        return ['count' => 0];
    }

    public function settings(Request $r)
    {
        $user = $r->user();
        $prefs = ($user->preferences ?? []) + Guest::DEFAULTS;
        if ($r->isMethod('put')) {
            $data = $r->validate(array_fill_keys(array_keys($prefs), 'sometimes|boolean'));
            $user->preferences = $data + $prefs;
            $user->save();

            return $user->preferences;
        }

        return $prefs;
    }

    public function push(Request $r)
    {
        $data = $r->validate(['endpoint' => ['required', 'url:https', 'max:2048', 'regex:~^https://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)?push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com)/[^\s]+$~D']]);
        $key = hash('sha256', $data['endpoint']);
        $owner = ['guest_id' => $r->user()->id, 'fingerprint' => $key];
        $query = DB::table('push_subscriptions')->where($owner);
        if ($r->isMethod('delete')) {
            $query->delete();
        } else {
            $r->validate(['visible' => 'sometimes|boolean']);
            $until = $r->boolean('visible') ? now()->addSeconds(50) : null;
            if ($r->isMethod('patch')) {
                $query->update(['visible_until' => $until]);
            } else {
                $data += $r->validate(['keys' => 'required|array:p256dh,auth', 'keys.p256dh' => ['required', 'string', 'regex:/^B[A-Za-z0-9_-]{86}$/D'], 'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D']]);
                abort_if(DB::table('push_subscriptions')->where('fingerprint', $key)->where('guest_id', '!=', $owner['guest_id'])->exists(), 409);
                DB::table('push_subscriptions')->updateOrInsert($owner, ['subscription' => json_encode($data), 'visible_until' => $until]);
            }
        }

        return response()->noContent();
    }
}
