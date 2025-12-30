<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_code',
        'client_id',
        'assigned_engineer_id',
        'delivery_manager_id',
        'issue_type',
        'technology_stack',
        'urgency',
        'deadline',
        'description',
        'status',
        'review_fee_paid',
        'final_amount',
    ];

    protected $casts = [
        'status' => TicketStatus::class,
        'review_fee_paid' => 'boolean',
        'final_amount' => 'decimal:2',
        'deadline' => 'datetime',
    ];

    // Relationships
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function assignedEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_engineer_id');
    }

    public function deliveryManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_manager_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function chat(): HasOne
    {
        return $this->hasOne(Chat::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function engineerReview(): HasOne
    {
        return $this->hasOne(EngineerReview::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    // Business Logic Methods
    public function canTransitionTo(TicketStatus $nextStatus): bool
    {
        return $this->status->isTransitionValid($nextStatus);
    }

    public function transitionTo(TicketStatus $nextStatus): bool
    {
        if (!$this->canTransitionTo($nextStatus)) {
            return false;
        }

        $this->status = $nextStatus;
        return $this->save();
    }

    public function getReviewPayment(): ?Payment
    {
        return $this->payments()->where('payment_type', 'REVIEW')->first();
    }

    public function getFinalPayment(): ?Payment
    {
        return $this->payments()->where('payment_type', 'FINAL')->first();
    }

    public function allTasksCompleted(): bool
    {
        return !$this->tasks()->where('status', '!=', 'COMPLETED')->exists();
    }

    public function canRefundFinalPayment(): bool
    {
        return $this->status->value !== TicketStatus::IN_PROGRESS->value
            && $this->status->value !== TicketStatus::QA_IN_PROGRESS->value
            && $this->status->value !== TicketStatus::RESOLVED->value
            && $this->status->value !== TicketStatus::CLOSED->value;
    }
}
