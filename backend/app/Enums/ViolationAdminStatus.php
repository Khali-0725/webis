<?php

namespace App\Enums;

/**
 * Administrator disposition of a chat violation record.
 */
enum ViolationAdminStatus: string
{
    case Open = 'open';
    case Reviewed = 'reviewed';
    case Dismissed = 'dismissed';
    case Actioned = 'actioned';

    /**
     * Returns the display label for the current enum value.
     */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Reported',
            self::Reviewed => 'Under Review',
            self::Dismissed => 'Dismissed',
            self::Actioned => 'Action Taken',
        };
    }

    /**
     * Returns the stored enum values as an array for validation and filters.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
