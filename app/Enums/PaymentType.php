<?php

namespace App\Enums;

enum PaymentType: string
{
    case REVIEW = 'REVIEW';
    case FINAL = 'FINAL';

    public function label(): string
    {
        return match ($this) {
            self::REVIEW => 'Review Fee',
            self::FINAL => 'Final Amount',
        };
    }
}
