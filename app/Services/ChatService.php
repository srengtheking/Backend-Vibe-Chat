<?php

namespace App\Services;

use App\Events\ChatMessageSent;
use App\Events\MessageDeleted;
use App\Events\MessagePinned;
use App\Events\MessageUpdated;
use App\Jobs\NotifyGroup;
use App\Models\ChatMessage;
use App\Models\Guest;
use App\Repositories\ChatRepositoryInterface;
use Illuminate\Support\Collection;

class ChatService
{
    protected ChatRepositoryInterface $chatRepository;

    protected SpamFilterService $spamFilter;

    public function __construct(ChatRepositoryInterface $chatRepository, SpamFilterService $spamFilter)
    {
        $this->chatRepository = $chatRepository;
        $this->spamFilter = $spamFilter;
    }

    public function getRecentMessages(int $limit = 50, ?int $groupChatId = null): Collection
    {
        return $this->chatRepository->getRecent($limit, $groupChatId);
    }

    public function sendMessage(array $data, Guest $guest, $mediaFile = null): ChatMessage
    {
        if (! empty($data['reply_to_id'])) {
            abort_unless(ChatMessage::whereKey($data['reply_to_id'])->where('group_chat_id', $data['group_chat_id'] ?? null)->exists(), 422);
        }
        // Idempotency check on client_id (UUID) for offline queue retries
        if (! empty($data['client_id'])) {
            $existing = $this->chatRepository->findByClientId($data['client_id']);
            if ($existing) {
                abort_unless($existing->guest_id === $guest->id, 403);

                return $existing;
            }
        }

        // Profanity Check (only if content is present)
        if (! empty($data['content'])) {
            $this->spamFilter->checkText($data['content'], 'content');
        }

        $data['guest_id'] = $guest->id;

        if ($mediaFile) {
            $path = \App\Support\ChatMedia::store($mediaFile, 'vibechat/chat', $data['media_type'] ?? null);
            $data['media_path'] = $path;

            if (! isset($data['media_type'])) {
                $mime = $mediaFile->getClientMimeType();
                if (str_contains($mime, 'video')) {
                    $data['media_type'] = 'video';
                } elseif (str_contains($mime, 'audio') || str_contains($mime, 'octet-stream') || str_contains($mime, 'webm')) {
                    $data['media_type'] = 'voice';
                } elseif (str_contains($mime, 'image')) {
                    $data['media_type'] = 'image';
                } else {
                    $data['media_type'] = 'file';
                }
            }
        }

        $message = $this->chatRepository->create($data);

        if ($message->group_chat_id) {
            rescue(fn () => NotifyGroup::dispatch($message->id));
        }
        rescue(fn () => event(new ChatMessageSent($message)));

        return $message;
    }

    public function updateMessage(ChatMessage $message, string $content): ChatMessage
    {
        $this->spamFilter->checkText($content, 'content');

        $message->update([
            'content' => $content,
            'edited_at' => now(),
        ]);

        $message->load(['guest', 'replyTo']);
        broadcast(new MessageUpdated($message))->toOthers();

        return $message;
    }

    public function deleteMessage(ChatMessage $message): void
    {
        $messageId = $message->id;
        $groupChatId = $message->group_chat_id;

        $message->delete();

        broadcast(new MessageDeleted($messageId, $groupChatId))->toOthers();
    }

    public function pinMessage(ChatMessage $message): ChatMessage
    {
        $message->update(['pinned_at' => now()]);
        $message->load(['guest', 'replyTo']);

        broadcast(new MessagePinned($message))->toOthers();

        return $message;
    }

    public function unpinMessage(ChatMessage $message): ChatMessage
    {
        $message->update(['pinned_at' => null]);
        $message->load(['guest', 'replyTo']);

        broadcast(new MessagePinned($message))->toOthers();

        return $message;
    }
}
