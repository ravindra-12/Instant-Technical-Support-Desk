<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\ChatMessage;
use Pusher\Pusher;

class PusherService
{
    protected ?Pusher $pusher = null;
    protected bool $enabled;

    public function __construct()
    {
        $this->enabled = config('services.pusher.enabled', false);

        if ($this->enabled) {
            $this->pusher = new Pusher(
                config('services.pusher.key'),
                config('services.pusher.secret'),
                config('services.pusher.app_id'),
                [
                    'cluster' => config('services.pusher.options.cluster'),
                    'useTLS' => true,
                ]
            );
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function broadcastMessage(ChatMessage $message): bool
    {
        if (!$this->isEnabled()) {
            return true; // Silently succeed if disabled
        }

        $chat = $message->chat;
        $channelName = "chat.{$chat->id}";

        try {
            $this->pusher->trigger(
                $channelName,
                'message.sent',
                [
                    'id' => $message->id,
                    'chat_id' => $chat->id,
                    'sender_id' => $message->sender_id,
                    'sender_name' => $message->sender->name,
                    'message_type' => $message->message_type->value,
                    'message' => $message->message,
                    'file_url' => $message->file_url,
                    'created_at' => $message->created_at->toIso8601String(),
                ]
            );

            return true;
        } catch (\Exception $e) {
            \Log::error('Pusher broadcast failed: ' . $e->getMessage());
            return false;
        }
    }

    public function broadcastChatActivated(Chat $chat): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        $channelName = "chat.{$chat->id}";

        try {
            $this->pusher->trigger(
                $channelName,
                'chat.activated',
                [
                    'chat_id' => $chat->id,
                    'is_active' => true,
                ]
            );

            return true;
        } catch (\Exception $e) {
            \Log::error('Pusher activation broadcast failed: ' . $e->getMessage());
            return false;
        }
    }

    public function broadcastChatDeactivated(Chat $chat): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        $channelName = "chat.{$chat->id}";

        try {
            $this->pusher->trigger(
                $channelName,
                'chat.deactivated',
                [
                    'chat_id' => $chat->id,
                    'is_active' => false,
                ]
            );

            return true;
        } catch (\Exception $e) {
            \Log::error('Pusher deactivation broadcast failed: ' . $e->getMessage());
            return false;
        }
    }

    public function broadcastTicketUpdate(Chat $chat, string $event, array $data): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        $channelName = "chat.{$chat->id}";

        try {
            $this->pusher->trigger($channelName, $event, $data);
            return true;
        } catch (\Exception $e) {
            \Log::error('Pusher broadcast failed: ' . $e->getMessage());
            return false;
        }
    }

    public function getAuthToken(string $socketId, string $channelName): ?array
    {
        if (!$this->isEnabled()) {
            return null;
        }

        try {
            return $this->pusher->socket_auth($channelName, $socketId);
        } catch (\Exception $e) {
            \Log::error('Pusher auth failed: ' . $e->getMessage());
            return null;
        }
    }
}
