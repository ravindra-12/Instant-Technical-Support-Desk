<?php

namespace App\Http\Controllers\Api;

use App\Enums\MessageType;
use App\Http\Requests\SendChatMessageRequest;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Ticket;
use App\Services\AuthorizationService;
use App\Services\PusherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    public function __construct(
        private AuthorizationService $authorizationService,
        private PusherService $pusherService,
    ) {}

    /**
     * @OA\Get(
     *     path="/api/chats/{id}",
     *     summary="Get chat with messages",
     *     description="Retrieve chat details and all messages. Messages are ordered chronologically.",
     *     tags={"Chat"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Chat ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Chat fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="chat", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_id", type="integer"),
     *                 @OA\Property(property="is_active", type="boolean"),
     *                 @OA\Property(property="messages", type="array",
     *                     @OA\Items(type="object",
     *                         @OA\Property(property="id", type="integer"),
     *                         @OA\Property(property="sender_id", type="integer"),
     *                         @OA\Property(property="message_type", type="string", enum={"TEXT","FILE","SYSTEM"}),
     *                         @OA\Property(property="message", type="string"),
     *                         @OA\Property(property="file_url", type="string"),
     *                         @OA\Property(property="sender", type="object"),
     *                         @OA\Property(property="created_at", type="string", format="date-time")
     *                     )
     *                 ),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Chat not found")
     * )
     */
    public function getChat(Request $request, Chat $chat): JsonResponse
    {
        try {
            if (!$this->authorizationService->canViewChat($request->user(), $chat)) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }

            $chat->load(['messages' => function ($query) {
                $query->orderBy('created_at', 'asc');
            }, 'messages.sender']);

            return response()->json([
                'chat' => $chat,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch chat',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/chats/ticket/{ticket_id}",
     *     summary="Get chat by ticket",
     *     description="Retrieve chat for a specific ticket. Chat becomes available after engineer review is submitted.",
     *     tags={"Chat"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="ticket_id",
     *         in="path",
     *         description="Ticket ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Chat fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="chat", type="object")
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Chat not found")
     * )
     */
    public function getChatByTicket(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            if (!$this->authorizationService->canViewTicket($request->user(), $ticket)) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }

            $chat = $ticket->chat;

            if (!$chat) {
                return response()->json([
                    'message' => 'Chat not found',
                ], 404);
            }

            $chat->load(['messages' => function ($query) {
                $query->orderBy('created_at', 'asc');
            }, 'messages.sender']);

            return response()->json([
                'chat' => $chat,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch chat',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/chats/messages",
     *     summary="Send chat message",
     *     description="Send text or file message to chat. Files are limited to 5MB. Chat must be active. Client and Delivery Manager can send, Engineer can view only.",
     *     tags={"Chat"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"chat_id","message_type","message"},
     *                 @OA\Property(property="chat_id", type="integer", example=1),
     *                 @OA\Property(property="message_type", type="string", enum={"TEXT","FILE","SYSTEM"}, example="TEXT"),
     *                 @OA\Property(property="message", type="string", example="This is a message"),
     *                 @OA\Property(property="file", type="string", format="binary", description="Optional file (max 5MB)")
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Message sent successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Message sent successfully"),
     *             @OA\Property(property="chat_message", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="chat_id", type="integer"),
     *                 @OA\Property(property="sender_id", type="integer"),
     *                 @OA\Property(property="message_type", type="string"),
     *                 @OA\Property(property="message", type="string"),
     *                 @OA\Property(property="file_url", type="string"),
     *                 @OA\Property(property="sender", type="object"),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=400, description="Chat locked or invalid message type"),
     *     @OA\Response(response=403, description="Forbidden - No permission to send messages"),
     *     @OA\Response(response=404, description="Chat not found")
     * )
     */
    public function sendMessage(SendChatMessageRequest $request): JsonResponse
    {
        try {
            $chat = Chat::findOrFail($request->chat_id);
            $user = $request->user();

            // Verify authorization
            if (!$this->authorizationService->canSendChatMessage($user, $chat)) {
                return response()->json([
                    'message' => 'Forbidden: Cannot send message',
                ], 403);
            }

            // Check if chat is locked
            if ($chat->isLocked()) {
                return response()->json([
                    'message' => 'Chat is locked',
                ], 400);
            }

            $fileUrl = null;

            // Handle file upload
            if ($request->hasFile('file') && $request->message_type === 'FILE') {
                $file = $request->file('file');
                $path = Storage::disk('public')->putFile('chat_files/' . $chat->id, $file);
                $fileUrl = Storage::disk('public')->url($path);
            }

            // Create message
            $message = ChatMessage::create([
                'chat_id' => $chat->id,
                'sender_id' => $user->id,
                'message_type' => MessageType::tryFrom($request->message_type),
                'message' => $request->message,
                'file_url' => $fileUrl,
            ]);

            $message->load('sender');

            // Broadcast via Pusher
            $this->pusherService->broadcastMessage($message);

            return response()->json([
                'message' => 'Message sent successfully',
                'chat_message' => $message,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to send message',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/chats/{id}/messages",
     *     summary="List chat messages",
     *     description="Get paginated list of messages for a chat (50 per page).",
     *     tags={"Chat"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Chat ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *         required=false,
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Messages fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="messages", type="object")
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Chat not found")
     * )
     */
    public function listMessages(Request $request, Chat $chat): JsonResponse
    {
        try {
            if (!$this->authorizationService->canViewChat($request->user(), $chat)) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }

            $messages = $chat->messages()
                ->with('sender')
                ->orderBy('created_at', 'asc')
                ->paginate(50);

            return response()->json([
                'messages' => $messages,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch messages',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function getPusherAuthToken(Request $request): JsonResponse
    {
        try {
            $socketId = $request->input('socket_id');
            $channelName = $request->input('channel_name');

            if (!$socketId || !$channelName) {
                return response()->json([
                    'message' => 'Invalid request',
                ], 400);
            }

            // Verify user can access this channel
            $chatId = explode('.', $channelName)[1] ?? null;
            if (!$chatId) {
                return response()->json([
                    'message' => 'Invalid channel',
                ], 400);
            }

            $chat = Chat::findOrFail($chatId);
            if (!$this->authorizationService->canViewChat($request->user(), $chat)) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }

            $token = $this->pusherService->getAuthToken($socketId, $channelName);

            return response()->json($token ?? [], $token ? 200 : 500);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to authenticate',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
