<?php

namespace App\Http\Controllers;

use App\Events\CallSignal;
use App\Models\Guest;
use Illuminate\Http\Request;

class CallController extends Controller
{
    public function ice(Request $request)
    {
        $servers = [['urls' => 'stun:stun.l.google.com:19302']];
        if (config('services.turn.url') && config('services.turn.secret')) {
            $username = (time() + 3600).':'.$request->user()->id;
            $servers[] = [
                'urls' => config('services.turn.url'),
                'username' => $username,
                'credential' => base64_encode(hash_hmac('sha1', $username, config('services.turn.secret'), true)),
            ];
        }

        return response()->json($servers)->header('Cache-Control', 'no-store');
    }

    public function __invoke(Request $request, Guest $recipient)
    {
        $caller = $request->user();
        abort_if($caller->is($recipient), 422);
        $data = $request->validate([
            'id' => 'required|uuid',
            'type' => 'required|in:voice,video',
            'kind' => 'required|in:offer,answer,end',
            'sdp' => 'exclude_if:kind,end|required|string|max:8500',
        ]);
        $data += ['from' => $caller->id, 'nickname' => $caller->nickname, 'avatar' => $caller->avatar_url];
        abort_if(strlen(json_encode($data)) > 9800, 422);
        event(new CallSignal($recipient->id, $data));

        return response()->noContent();
    }
}
