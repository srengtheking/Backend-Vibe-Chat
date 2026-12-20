<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateChatMessageRequest;
use App\Http\Requests\UpdateChatMessageRequest;
use App\Http\Resources\ChatMessageResource;
use App\Models\ChatMessage;
use App\Services\ChatService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

class ChatMessageController extends Controller
{
    use AuthorizesRequests;

    protected ChatService $chatService;

    public function __construct(ChatService $chatService)
    {
        $this->chatService = $chatService;
    }

    /**
     * Get recent chat messages.
     */
    public function index(Request $request)
    {
        $limit = $request->query('limit', 50);
        $groupChatId = $request->query('group_chat_id');

        if ($groupChatId) {
            $groupChatRepo = app(\App\Repositories\GroupChatRepositoryInterface::class);
            if (!$groupChatRepo->isMember((int) $groupChatId, $request->user()->id)) {
                return response()->json(['error' => 'Forbidden. You are not a member of this group chat.'], 403);
            }
        }

        if ($request->has('after_id')) {
            $request->validate(['after_id' => 'required|integer|min:0']);
            $messages = ChatMessage::with(['guest', 'replyTo.guest'])
                ->where('group_chat_id', $groupChatId ?: null)
                ->where('id', '>', $request->integer('after_id'))
                ->orderBy('id')->limit(100)->get();

            return ChatMessageResource::collection($messages);
        }

        $messages = $this->chatService->getRecentMessages($limit, $groupChatId ? (int) $groupChatId : null);

        return ChatMessageResource::collection($messages);
    }

    /**
     * Post a chat message (idempotent on client_id).
     */
    public function store(CreateChatMessageRequest $request)
    {
        $guest = $request->user();
        $groupChatId = $request->input('group_chat_id');

        if ($groupChatId) {
            $groupChatRepo = app(\App\Repositories\GroupChatRepositoryInterface::class);
            if (!$groupChatRepo->isMember((int) $groupChatId, $guest->id)) {
                return response()->json(['error' => 'Forbidden. You are not a member of this group chat.'], 403);
            }
        }

        $mediaFile = $request->file('media');
        $message = $this->chatService->sendMessage($request->validated(), $guest, $mediaFile);

        return new ChatMessageResource($message);
    }

    /**
     * Update an existing message (author only).
     */
    public function update(UpdateChatMessageRequest $request, ChatMessage $message)
    {
        $this->authorize('update', $message);

        $updated = $this->chatService->updateMessage($message, $request->validated()['content']);

        return new ChatMessageResource($updated);
    }

    /**
     * Soft-delete a message (author only).
     */
    public function destroy(ChatMessage $message)
    {
        $this->authorize('delete', $message);

        $this->chatService->deleteMessage($message);

        return response()->json(['deleted' => true, 'id' => $message->id]);
    }

    /**
     * Pin a message.
     */
    public function pin(ChatMessage $message)
    {
        $this->authorize('pin', $message);

        $pinned = $this->chatService->pinMessage($message);

        return new ChatMessageResource($pinned);
    }

    /**
     * Unpin a message.
     */
    public function unpin(ChatMessage $message)
    {
        $this->authorize('pin', $message);

        $unpinned = $this->chatService->unpinMessage($message);

        return new ChatMessageResource($unpinned);
    }
}
