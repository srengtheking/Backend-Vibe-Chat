<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreatePostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'anonymous' => 'sometimes|boolean', 'content' => 'required_without:media|nullable|string|min:3|max:1000',
            'gallery' => 'sometimes|array|max:3',
            'gallery.*' => 'required|image|mimes:jpeg,png,jpg,gif|max:10240',
            'media' => $this->hasFile('gallery') ? 'required|image|mimes:jpeg,png,jpg,gif|max:10240' : 'nullable|file|mimes:jpeg,png,jpg,gif,mp4,mov,avi|max:10240',
        ];
    }
}
