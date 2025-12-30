<?php

namespace App\Models;

use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'chat_id',
        'sender_id',
        'message_type',
        'message',
        'file_url',
    ];

    protected $casts = [
        'message_type' => MessageType::class,
    ];

    // Relationships
    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    // Business Logic
    public function isSystemMessage(): bool
    {
        return $this->message_type === MessageType::SYSTEM;
    }

    public function isFileMessage(): bool
    {
        return $this->message_type === MessageType::FILE;
    }
}
