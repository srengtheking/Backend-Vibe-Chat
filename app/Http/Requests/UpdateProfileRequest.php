<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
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
            'bio' => 'nullable|string|max:200', 'nickname' => 'required|string|min:3|max:20',
            'avatar_url' => 'nullable|string|max:2048',
        ];
    }
}
