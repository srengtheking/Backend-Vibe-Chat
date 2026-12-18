<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_id' => 'nullable|uuid',
            'content' => 'required_without:media|nullable|string|min:1|max:500',
            'media' => 'nullable|file|max:20480',
            'media_type' => 'nullable|string|in:voice,image,video,file',
            'group_chat_id' => 'nullable|integer',
            'reply_to_id' => 'nullable|integer|exists:chat_messages,id',
        ];
    }
}
