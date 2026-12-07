<?php

namespace App\Enums;

/**
 * Defines the allowed payment method type values used in database records and API responses.
 */
enum PaymentMethodType: string
{
    case QRCODE = 'QR CODE';
    // Existing deployments and bookings may still reference these historical channels.
    case QrPh = 'qrph';
    case Gcash = 'gcash';
    case Maya = 'maya';
    case Bank = 'bank';

    /**
     * Returns the display label for the current enum value.
     */
    public function label(): string
    {
        return match ($this) {
            self::QRCODE => 'QR code',
            self::QrPh => 'QR Ph',
            self::Gcash => 'GCash',
            self::Maya => 'Maya',
            self::Bank => 'Bank Transfer',
        };
    }

    /**
     * Evaluates uses qr image using the allowed enum values.
     */
    public function usesQrImage(): bool
    {
        return $this !== self::Bank;
    }

    /**
     * Evaluates supported values using the allowed enum values.
     */
    public static function supportedValues(): array
    {
        return [self::QRCODE->value, self::QrPh->value, self::Gcash->value, self::Maya->value];
    }

    /**
     * Returns the stored enum values as an array for validation and filters.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
