<?php

namespace App\Enums;

enum UserRole: string
{
    case CLIENT = 'CLIENT';
    case ENGINEER = 'ENGINEER';
    case DELIVERY_MANAGER = 'DELIVERY_MANAGER';
    case ADMIN = 'ADMIN';

    public function label(): string
    {
        return match ($this) {
            self::CLIENT => 'Client',
            self::ENGINEER => 'Engineer',
            self::DELIVERY_MANAGER => 'Delivery Manager',
            self::ADMIN => 'Admin',
        };
    }
}
