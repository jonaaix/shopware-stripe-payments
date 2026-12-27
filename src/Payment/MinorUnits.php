<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final class MinorUnits
{
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];
    private const WHOLE_AMOUNTS_ONLY = ['ISK', 'UGX'];

    public static function fromAmount(float $amount, string $currency): int
    {
        $currency = strtoupper($currency);

        return match (true) {
            // Stripe expects the third decimal of these currencies to be zero.
            \in_array($currency, self::THREE_DECIMAL, true) => (int) round($amount * 100) * 10,
            \in_array($currency, self::WHOLE_AMOUNTS_ONLY, true) => (int) round($amount) * 100,
            default => (int) round($amount * self::factor($currency)),
        };
    }

    public static function toAmount(int $minorUnits, string $currency): float
    {
        return $minorUnits / self::factor(strtoupper($currency));
    }

    private static function factor(string $currency): int
    {
        return match (true) {
            \in_array($currency, self::ZERO_DECIMAL, true) => 1,
            \in_array($currency, self::THREE_DECIMAL, true) => 1000,
            default => 100,
        };
    }
}
