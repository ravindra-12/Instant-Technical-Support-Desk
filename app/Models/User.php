<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'role',
        'name',
        'email',
        'phone',
        'company_name',
        'password',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'role' => UserRole::class,
    ];

    // JWT Implementation
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            'role' => $this->role->value,
        ];
    }

    // Relationships
    public function createdTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'client_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_engineer_id');
    }

    public function managedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'delivery_manager_id');
    }

    public function engineerReviews(): HasMany
    {
        return $this->hasMany(EngineerReview::class, 'engineer_id');
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_to');
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'sender_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'user_id');
    }

    // Role Check Methods
    public function isClient(): bool
    {
        return $this->role === UserRole::CLIENT;
    }

    public function isEngineer(): bool
    {
        return $this->role === UserRole::ENGINEER;
    }

    public function isDeliveryManager(): bool
    {
        return $this->role === UserRole::DELIVERY_MANAGER;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }
}

