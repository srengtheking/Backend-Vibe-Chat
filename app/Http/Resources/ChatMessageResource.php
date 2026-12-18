<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatMessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $replyToPayload = null;
        if ($this->reply_to_id) {
            $parent = $this->relationLoaded('replyTo') ? $this->replyTo : $this->replyTo()->first();
            if (!$parent || $parent->trashed()) {
                $replyToPayload = [
                    'id' => $this->reply_to_id,
                    'deleted' => true,
                    'author' => null,
                    'preview' => 'Message deleted',
                ];
            } else {
                $previewText = $parent->content ?: ($parent->media_type ? ucfirst($parent->media_type) . ' attachment' : '');
                $replyToPayload = [
                    'id' => $parent->id,
                    'deleted' => false,
                    'author' => $parent->guest?->nickname ?? 'User',
                    'preview' => Str::limit($previewText, 80),
                ];
            }
        }

        return [
            'id' => $this->id,
            'client_id' => $this->client_id,
            'content' => $this->content,
            'group_chat_id' => $this->group_chat_id,
            'reply_to_id' => $this->reply_to_id,
            'reply_to' => $replyToPayload,
            'media_url' => $this->media_path ? Storage::disk(config('filesystems.media'))->url($this->media_path) : null,
            'media_type' => $this->media_type,
            'pinned_at' => $this->pinned_at?->toIso8601String(),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'guest' => new GuestResource($this->whenLoaded('guest')),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
