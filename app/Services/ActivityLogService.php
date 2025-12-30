<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;

class ActivityLogService
{
    public function log(Ticket $ticket, User $user, string $action, ?string $details = null): ActivityLog
    {
        return ActivityLog::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'action' => $action,
            'details' => $details,
        ]);
    }

    public function logStatusChange(Ticket $ticket, User $user, string $oldStatus, string $newStatus): ActivityLog
    {
        return $this->log(
            $ticket,
            $user,
            'STATUS_CHANGED',
            "Status changed from {$oldStatus} to {$newStatus}"
        );
    }

    public function logReviewSubmission(Ticket $ticket, User $engineer): ActivityLog
    {
        return $this->log(
            $ticket,
            $engineer,
            'ENGINEER_REVIEW_SUBMITTED',
            'Engineer submitted review'
        );
    }

    public function logProposalSent(Ticket $ticket, User $deliveryManager, float $finalAmount): ActivityLog
    {
        return $this->log(
            $ticket,
            $deliveryManager,
            'PROPOSAL_SENT',
            "Proposal sent with final amount: ₹{$finalAmount}"
        );
    }

    public function logPaymentCompleted(Ticket $ticket, User $user, string $paymentType): ActivityLog
    {
        return $this->log(
            $ticket,
            $user,
            'PAYMENT_COMPLETED',
            "{$paymentType} payment completed"
        );
    }

    public function logSLABreach(Ticket $ticket, User $user, string $action): ActivityLog
    {
        return ActivityLog::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'action' => $action,
            'details' => 'SLA breached',
            'sla_breach_at' => Carbon::now(),
        ]);
    }

    public function checkAndLogReviewSLABreach(Ticket $ticket): bool
    {
        $reviewPayment = $ticket->getReviewPayment();

        if (!$reviewPayment || !$reviewPayment->isCompleted()) {
            return false;
        }

        // SLA: Review within 20 minutes
        $createdAt = $ticket->created_at;
        $reviewCompletedAt = $reviewPayment->updated_at;
        $minutes = $createdAt->diffInMinutes($reviewCompletedAt);

        if ($minutes > 20) {
            $this->logSLABreach($ticket, $ticket->client, 'REVIEW_SLA_BREACH');
            return true;
        }

        return false;
    }

    public function checkAndLogProposalSLABreach(Ticket $ticket): bool
    {
        // SLA: Proposal within 30 minutes of review completion
        $review = $ticket->engineerReview;
        if (!$review) {
            return false;
        }

        $reviewSubmittedAt = $review->created_at;
        $now = Carbon::now();
        $minutes = $reviewSubmittedAt->diffInMinutes($now);

        if ($minutes > 30) {
            $this->logSLABreach($ticket, $ticket->client, 'PROPOSAL_SLA_BREACH');
            return true;
        }

        return false;
    }

    public function checkAndLogChatReplaySLABreach(Ticket $ticket): bool
    {
        // SLA: Chat reply within 15 minutes
        // This would be checked when messages are sent
        // Implementation depends on your chat logic
        return false;
    }
}
