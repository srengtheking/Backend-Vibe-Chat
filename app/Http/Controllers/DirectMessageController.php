<?php

namespace App\Http\Controllers;

use App\Events\DirectChanged;
use App\Events\DirectMessageSent;
use App\Models\DirectMessage;
use App\Models\Guest;
use App\Notifications\Activity;
use App\Services\SpamFilterService;
use Illuminate\Http\Request;

class DirectMessageController extends Controller
{
    /**
     * Get 1-on-1 message logs between auth guest and receiver.
     */
    public function index(Request $request, $receiverId)
    {
        $guestId = $request->user()->id;
        $receiverId = (int) $receiverId;

        $request->validate(['after_id' => 'sometimes|integer|min:0']);
        // Mark incoming messages as read
        DirectMessage::where('sender_id', $receiverId)
            ->where('receiver_id', $guestId)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $messages = DirectMessage::with(['sender', 'receiver', 'parent.sender'])
            ->where('id', '>', $request->integer('after_id'))
            ->where(function ($thread) use ($guestId, $receiverId) {
                $thread->where(['sender_id' => $guestId, 'receiver_id' => $receiverId])
                    ->orWhere(['sender_id' => $receiverId, 'receiver_id' => $guestId]);
            })
            ->orderBy('id', $request->has('after_id') ? 'asc' : 'desc')
            ->take(100)->get();
        if (! $request->has('after_id')) {
            $messages = $messages->reverse()->values();
        }

        return response()->json([
            'data' => $messages->map(function ($msg) {
                return [
                    'id' => $msg->id, 'reply_to' => $msg->replyData(), 'pinned_at' => $msg->pinned_at, 'edited_at' => $msg->edited_at,
                    'sender_id' => $msg->sender_id,
                    'receiver_id' => $msg->receiver_id,
                    'content' => $msg->content,
                    'media_url' => $msg->media_url,
                    'media_type' => $msg->media_type,
                    'is_read' => (bool) $msg->is_read,
                    'created_at' => $msg->created_at->toIso8601String(),
                    'sender' => [
                        'id' => $msg->sender->id,
                        'nickname' => $msg->sender->nickname,
                        'avatar_url' => $msg->sender->avatar_url,
                    ],
                    'receiver' => [
                        'id' => $msg->receiver->id,
                        'nickname' => $msg->receiver->nickname,
                        'avatar_url' => $msg->receiver->avatar_url,
                    ],
                ];
            }),
        ]);
    }

    /**
     * Post a new direct message.
     */
    public function action(Request $request, DirectMessage $message)
    {
        $action = match ($request->method()) {
            'PUT' => 'update','DELETE' => 'delete',default => 'pin'
        };
        \Gate::authorize($action, $message);
        if ($action === 'delete') {
            $message->delete();
        } elseif ($action === 'pin') {
            $message->update(['pinned_at' => $message->pinned_at ? null : now()]);
        } else {
            $data = $request->validate(['content' => 'required|string|max:500']);
            app(SpamFilterService::class)->checkText($data['content'], 'content');
            $message->update($data + ['edited_at' => now()]);
        }
        event(new DirectChanged($message->id, $message->sender_id, $message->receiver_id));

        return response()->noContent();
    }

    public function store(Request $request)
    {
        $request->validate([
            'reply_to_id' => 'nullable|integer', 'receiver_id' => 'required|integer|exists:guests,id',
            'content' => 'required_without:media|nullable|string|max:500',
            'media' => 'nullable|file|max:20480',
            'media_type' => 'nullable|string|in:voice,image,video',
        ]);

        $guest = $request->user();
        $receiverId = $request->input('receiver_id');
        $content = $request->input('content');
        $mediaFile = $request->file('media');

        // Profanity Check
        if ($content) {
            $spamFilter = app(SpamFilterService::class);
            $spamFilter->checkText($content, 'content');
        }

        $data = [
            'sender_id' => $guest->id,
            'receiver_id' => (int) $receiverId,
            'content' => $content,
        ];

        if ($mediaFile) {

            $mime = $mediaFile->getClientMimeType();
            if ($request->media_type === 'voice' && preg_match('~^(audio/|video/(webm|mp4)|application/octet-stream)~', $mime)) {
                $data['media_type'] = 'voice';
            } elseif (str_contains($mime, 'video')) {
                $data['media_type'] = 'video';
            } elseif (str_contains($mime, 'audio') || str_contains($mime, 'octet-stream') || str_contains($mime, 'webm')) {
                $data['media_type'] = 'voice';
            } else {
                $data['media_type'] = 'image';
            }
            $data['media_path'] = \App\Support\ChatMedia::store($mediaFile, 'vibechat/direct_messages', $data['media_type']);
        }

        if ($request->reply_to_id) {
            $parent = DirectMessage::findOrFail($request->reply_to_id);
            abort_unless(($parent->sender_id == $guest->id && $parent->receiver_id == $receiverId) || ($parent->receiver_id == $guest->id && $parent->sender_id == $receiverId), 403);
            $data['reply_to_id'] = $parent->id;
        }
        $message = DirectMessage::create($data);
        $message->load(['sender', 'receiver']);

        rescue(fn () => Activity::send($guest, $message->receiver, 'messages', 'sent you a message', '/chat?dm='.$guest->id));
        rescue(fn () => event(new DirectMessageSent($message)));

        return response()->json([
            'data' => [
                'id' => $message->id,
                'sender_id' => $message->sender_id,
                'receiver_id' => $message->receiver_id,
                'content' => $message->content,
                'media_url' => $message->media_url,
                'media_type' => $message->media_type,
                'is_read' => (bool) $message->is_read,
                'created_at' => $message->created_at->toIso8601String(),
                'sender' => [
                    'id' => $message->sender->id,
                    'nickname' => $message->sender->nickname,
                    'avatar_url' => $message->sender->avatar_url,
                ],
                'receiver' => [
                    'id' => $message->receiver->id,
                    'nickname' => $message->receiver->nickname,
                    'avatar_url' => $message->receiver->avatar_url,
                ],
            ],
        ]);
    }

    /**
     * Get the active conversations list for the sidebar.
     */
    public function conversations(Request $request)
    {
        $guestId = $request->user()->id;

        $senderIds = DirectMessage::where('receiver_id', $guestId)->pluck('sender_id')->toArray();
        $receiverIds = DirectMessage::where('sender_id', $guestId)->pluck('receiver_id')->toArray();

        $participantIds = array_unique(array_merge($senderIds, $receiverIds));

        $participants = Guest::whereIn('id', $participantIds)
            ->where('id', '!=', $guestId)
            ->get();

        $conversations = $participants->map(function ($participant) use ($guestId) {
            $lastMessage = DirectMessage::where(function ($q) use ($guestId, $participant) {
                $q->where('sender_id', $guestId)->where('receiver_id', $participant->id);
            })->orWhere(function ($q) use ($guestId, $participant) {
                $q->where('sender_id', $participant->id)->where('receiver_id', $guestId);
            })
                ->orderBy('created_at', 'desc')
                ->first();

            $unreadCount = DirectMessage::where('sender_id', $participant->id)
                ->where('receiver_id', $guestId)
                ->where('is_read', false)
                ->count();

            return [
                'id' => $participant->id,
                'nickname' => $participant->nickname,
                'avatar_url' => $participant->avatar_url,
                'last_message' => $lastMessage ? [
                    'content' => $lastMessage->content,
                    'media_type' => $lastMessage->media_type,
                    'created_at' => $lastMessage->created_at->toIso8601String(),
                ] : null,
                'unread_count' => $unreadCount,
            ];
        });

        $sortedConversations = $conversations->sortByDesc(function ($c) {
            return $c['last_message'] ? $c['last_message']['created_at'] : '';
        })->values();

        return response()->json(['data' => $sortedConversations]);
    }
}
