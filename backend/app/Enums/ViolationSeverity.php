<?php

namespace App\Enums;

/**
 * How seriously the moderation filter rates a detected violation.
 */
enum ViolationSeverity: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    /**
     * Returns the display label for the current enum value.
     */
    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Medium => 'Medium',
            self::High => 'High',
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
