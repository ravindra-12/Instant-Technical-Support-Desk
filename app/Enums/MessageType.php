<?php

namespace App\Enums;

enum MessageType: string
{
    case TEXT = 'TEXT';
    case FILE = 'FILE';
    case SYSTEM = 'SYSTEM';

    public function label(): string
    {
        return match ($this) {
            self::TEXT => 'Text',
            self::FILE => 'File',
            self::SYSTEM => 'System',
        };
    }
}
