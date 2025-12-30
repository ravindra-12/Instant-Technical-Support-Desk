<?php

namespace App\Enums;

enum TicketStatus: string
{
    case PAYMENT_PENDING = 'PAYMENT_PENDING';
    case REVIEW_PENDING = 'REVIEW_PENDING';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case PROPOSAL_SENT = 'PROPOSAL_SENT';
    case AWAITING_FINAL_PAYMENT = 'AWAITING_FINAL_PAYMENT';
    case IN_PROGRESS = 'IN_PROGRESS';
    case QA_IN_PROGRESS = 'QA_IN_PROGRESS';
    case RESOLVED = 'RESOLVED';
    case CLOSED = 'CLOSED';

    public function label(): string
    {
        return match ($this) {
            self::PAYMENT_PENDING => 'Payment Pending',
            self::REVIEW_PENDING => 'Review Pending',
            self::UNDER_REVIEW => 'Under Review',
            self::PROPOSAL_SENT => 'Proposal Sent',
            self::AWAITING_FINAL_PAYMENT => 'Awaiting Final Payment',
            self::IN_PROGRESS => 'In Progress',
            self::QA_IN_PROGRESS => 'QA In Progress',
            self::RESOLVED => 'Resolved',
            self::CLOSED => 'Closed',
        };
    }

    public function isTransitionValid(TicketStatus $nextStatus): bool
    {
        $transitions = [
            self::PAYMENT_PENDING => [self::REVIEW_PENDING],
            self::REVIEW_PENDING => [self::UNDER_REVIEW],
            self::UNDER_REVIEW => [self::PROPOSAL_SENT],
            self::PROPOSAL_SENT => [self::AWAITING_FINAL_PAYMENT],
            self::AWAITING_FINAL_PAYMENT => [self::IN_PROGRESS],
            self::IN_PROGRESS => [self::QA_IN_PROGRESS],
            self::QA_IN_PROGRESS => [self::RESOLVED],
            self::RESOLVED => [self::CLOSED],
        ];

        return in_array($nextStatus, $transitions[$this->value] ?? []);
    }
}
