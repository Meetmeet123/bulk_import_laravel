<?php

namespace App\Enums;

enum OrderImportStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed,
            self::Failed,
            self::Cancelled => true,
            default => false,
        };
    }
}
