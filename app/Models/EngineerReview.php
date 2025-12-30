<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EngineerReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_id',
        'engineer_id',
        'root_cause',
        'fix_plan',
        'estimated_hours',
    ];

    protected $casts = [
        'estimated_hours' => 'integer',
    ];

    // Relationships
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }
}
