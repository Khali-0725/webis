<?php

namespace App\Enums;

enum PaymentMethodType: string
{
    case QRCODE = 'QR CODE';
    // Existing deployments and bookings may still reference these historical channels.
    case QrPh = 'qrph';
    case Gcash = 'gcash';
    case Maya = 'maya';
    case Bank = 'bank';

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

    public function usesQrImage(): bool
    {
        return $this !== self::Bank;
    }

    public static function supportedValues(): array
    {
        return [self::QRCODE->value, self::QrPh->value, self::Gcash->value, self::Maya->value];
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
