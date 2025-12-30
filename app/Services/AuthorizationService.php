<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\Ticket;
use App\Models\User;

class AuthorizationService
{
    public function canViewTicket(User $user, Ticket $ticket): bool
    {
        // Client can view their own tickets
        if ($user->isClient() && $ticket->client_id === $user->id) {
            return true;
        }

        // Assigned engineer can view
        if ($user->isEngineer() && $ticket->assigned_engineer_id === $user->id) {
            return true;
        }

        // Assigned delivery manager can view
        if ($user->isDeliveryManager() && $ticket->delivery_manager_id === $user->id) {
            return true;
        }

        // Admin can view all
        if ($user->isAdmin()) {
            return true;
        }

        return false;
    }

    public function canSubmitEngineerReview(User $user, Ticket $ticket): bool
    {
        // Only assigned engineer can submit review
        return $user->isEngineer() && $ticket->assigned_engineer_id === $user->id;
    }

    public function canSendProposal(User $user, Ticket $ticket): bool
    {
        // Only delivery manager assigned to ticket can send proposal
        return $user->isDeliveryManager() && $ticket->delivery_manager_id === $user->id;
    }

    public function canSendChatMessage(User $user, Chat $chat): bool
    {
        // Only client and delivery manager can send messages
        // Engineer is read-only
        if (!$user->isClient() && !$user->isDeliveryManager()) {
            return false;
        }

        // Client must be the ticket client
        if ($user->isClient() && $chat->ticket->client_id !== $user->id) {
            return false;
        }

        // Delivery manager must be assigned
        if ($user->isDeliveryManager() && $chat->ticket->delivery_manager_id !== $user->id) {
            return false;
        }

        return true;
    }

    public function canViewChat(User $user, Chat $chat): bool
    {
        // Client can view
        if ($user->isClient() && $chat->ticket->client_id === $user->id) {
            return true;
        }

        // Delivery manager can view
        if ($user->isDeliveryManager() && $chat->ticket->delivery_manager_id === $user->id) {
            return true;
        }

        // Engineer can view (read-only)
        if ($user->isEngineer() && $chat->ticket->assigned_engineer_id === $user->id) {
            return true;
        }

        // Admin can view all
        if ($user->isAdmin()) {
            return true;
        }

        return false;
    }

    public function canUpdateTaskStatus(User $user, Ticket $ticket): bool
    {
        // Only assigned engineer can update task status
        return $user->isEngineer() && $ticket->assigned_engineer_id === $user->id;
    }

    public function canRefundPayment(User $user, Ticket $ticket): bool
    {
        // Only admin or client can request refund
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isClient() && $ticket->client_id === $user->id && $ticket->canRefundFinalPayment();
    }
}
