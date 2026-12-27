<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final class MethodLabel
{
    private const CARD_BRANDS = [
        'amex' => 'American Express',
        'cartes_bancaires' => 'Cartes Bancaires',
        'diners' => 'Diners Club',
        'discover' => 'Discover',
        'eftpos_au' => 'eftpos',
        'jcb' => 'JCB',
        'mastercard' => 'Mastercard',
        'unionpay' => 'UnionPay',
        'visa' => 'Visa',
    ];
    private const WALLETS = ['apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay', 'link' => 'Link', 'samsung_pay' => 'Samsung Pay'];

    /**
     * @param array<string, mixed> $details `payment_method_details` of a charge
     */
    public static function fromDetails(array $details): ?string
    {
        $data = $details[$details['type'] ?? ''] ?? [];
        if (!isset($data['last4'])) {
            return null;
        }
        $brand = isset($data['brand']) ? (self::CARD_BRANDS[$data['brand']] ?? ucfirst($data['brand'])) : null;
        $wallet = self::WALLETS[$data['wallet']['type'] ?? ''] ?? null;

        return ($wallet === null ? '' : $wallet . ' · ') . trim($brand . ' •••• ' . $data['last4']);
    }
}
