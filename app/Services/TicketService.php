<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Chat;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;

class TicketService
{
    public function createTicket(User $client, array $data): Ticket
    {
        $data['ticket_code'] = $this->generateTicketCode();
        $data['client_id'] = $client->id;
        $data['status'] = TicketStatus::PAYMENT_PENDING;

        return Ticket::create($data);
    }

    public function generateTicketCode(): string
    {
        do {
            $code = 'TKT-' . strtoupper(Str::random(10));
        } while (Ticket::where('ticket_code', $code)->exists());

        return $code;
    }

    public function assignEngineerAndDeliveryManager(
        Ticket $ticket,
        User $engineer,
        User $deliveryManager
    ): bool {
        $ticket->assigned_engineer_id = $engineer->id;
        $ticket->delivery_manager_id = $deliveryManager->id;

        return $ticket->save();
    }

    public function createChatAfterReviewPayment(Ticket $ticket): Chat
    {
        // Chat is created but NOT activated yet
        return Chat::create([
            'ticket_id' => $ticket->id,
            'is_active' => false,
        ]);
    }

    public function activateChat(Chat $chat, Ticket $ticket, PusherService $pusherService): bool
    {
        $chat->activate();

        // Broadcast activation
        $pusherService->broadcastChatActivated($chat);

        // Send system message about proposal
        $this->sendSystemMessage(
            $chat,
            "Proposal has been sent. You can now communicate with the delivery manager."
        );

        return true;
    }

    public function sendSystemMessage(Chat $chat, string $message): void
    {
        $chat->messages()->create([
            'sender_id' => $chat->ticket->client_id,
            'message_type' => 'SYSTEM',
            'message' => $message,
        ]);
    }

    public function setFinalAmount(Ticket $ticket, float $amount): bool
    {
        $ticket->final_amount = $amount;
        return $ticket->save();
    }

    public function canClientPayReview(Ticket $ticket): bool
    {
        return !$ticket->review_fee_paid && $ticket->status === TicketStatus::PAYMENT_PENDING;
    }

    public function canClientPayFinal(Ticket $ticket): bool
    {
        return $ticket->review_fee_paid
            && $ticket->status === TicketStatus::PROPOSAL_SENT
            && $ticket->final_amount !== null;
    }

    public function markReviewFeePaid(Ticket $ticket): bool
    {
        $ticket->review_fee_paid = true;
        $ticket->status = TicketStatus::REVIEW_PENDING;

        return $ticket->save();
    }

    public function startInProgress(Ticket $ticket): bool
    {
        $ticket->status = TicketStatus::IN_PROGRESS;
        return $ticket->save();
    }

    public function moveToQA(Ticket $ticket): bool
    {
        if (!$ticket->allTasksCompleted()) {
            return false;
        }

        $ticket->status = TicketStatus::QA_IN_PROGRESS;
        return $ticket->save();
    }

    public function resolveTicket(Ticket $ticket): bool
    {
        $ticket->status = TicketStatus::RESOLVED;
        return $ticket->save();
    }

    public function closeTicket(Ticket $ticket): bool
    {
        if ($ticket->chat) {
            $ticket->chat->deactivate();
        }

        $ticket->status = TicketStatus::CLOSED;
        return $ticket->save();
    }
}
