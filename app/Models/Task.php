<?php

namespace App\Models;

use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_id',
        'assigned_to',
        'title',
        'description',
        'status',
    ];

    protected $casts = [
        'status' => TaskStatus::class,
    ];

    // Relationships
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    // Business Logic
    public function isCompleted(): bool
    {
        return $this->status === TaskStatus::COMPLETED;
    }

    public function markComplete(): bool
    {
        $this->status = TaskStatus::COMPLETED;
        return $this->save();
    }

    public function markInProgress(): bool
    {
        $this->status = TaskStatus::IN_PROGRESS;
        return $this->save();
    }
}
