<?php

namespace App\Enums;

/**
 * Administrator handling state of a user-submitted report.
 */
enum ReportStatus: string
{
    case Open = 'open';
    case Reviewing = 'reviewing';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    /**
     * Returns the display label for the current enum value.
     */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Reviewing => 'Under Review',
            self::Resolved => 'Resolved',
            self::Dismissed => 'Dismissed',
        };
    }

    /**
     * Evaluates is closed using the allowed enum values.
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Resolved, self::Dismissed], true);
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
