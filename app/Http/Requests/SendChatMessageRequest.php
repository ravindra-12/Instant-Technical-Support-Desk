<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'chat_id' => 'required|exists:chats,id',
            'message_type' => 'required|in:TEXT,FILE',
            'message' => 'required|string|min:1',
            'file' => 'nullable|file|max:5120', // 5MB max
        ];
    }
}
