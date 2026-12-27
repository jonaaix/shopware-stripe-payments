<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final readonly class IntentSnapshot
{
    public const EXPAND = ['latest_charge.balance_transaction'];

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

    public function __construct(
        public string $intentRef,
        public PaymentStatus $status,
        public int $amountReceived,
        public int $amountRefunded,
        public bool $isDisputed,
        public ?int $fee,
        public ?int $net,
        public ?string $settlementCurrency,
        public ?string $riskLevel,
        public ?string $methodLabel,
        public ?string $failureReason,
        public ?NextStep $nextStep,
    ) {
    }

    /**
     * @param array<string, mixed> $intent
     */
    public static function fromStripe(array $intent): self
    {
        $charge = \is_array($intent['latest_charge'] ?? null) ? $intent['latest_charge'] : [];
        $balance = \is_array($charge['balance_transaction'] ?? null) ? $charge['balance_transaction'] : [];
        $error = $intent['last_payment_error'] ?? [];

        return new self(
            $intent['id'],
            PaymentStatus::from($intent['status']),
            self::amountReceived($intent),
            (int) ($charge['amount_refunded'] ?? 0),
            (bool) ($charge['disputed'] ?? false),
            $balance['fee'] ?? null,
            $balance['net'] ?? null,
            isset($balance['currency']) ? strtoupper($balance['currency']) : null,
            $charge['outcome']['risk_level'] ?? null,
            self::label($charge['payment_method_details'] ?? []),
            $error['decline_code'] ?? $error['code'] ?? null,
            NextStep::fromStripe($intent['next_action'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $intent
     */
    private static function amountReceived(array $intent): int
    {
        // Stripe reports a partly paid bank transfer only through what is still missing.
        $missing = $intent['next_action']['display_bank_transfer_instructions']['amount_remaining'] ?? null;

        return $missing === null ? (int) ($intent['amount_received'] ?? 0) : (int) $intent['amount'] - (int) $missing;
    }

    /**
     * @param array<string, mixed> $details
     */
    private static function label(array $details): ?string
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
