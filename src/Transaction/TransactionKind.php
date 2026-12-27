<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

enum TransactionKind: string
{
    case Payment = 'payment';
    case Refund = 'refund';
    case Reversal = 'reversal';
    case Payout = 'payout';
    case Fee = 'fee';
    case Other = 'other';

    public static function fromReportingCategory(string $category): self
    {
        return match ($category) {
            'charge' => self::Payment,
            'refund', 'refund_failure', 'partial_capture_reversal' => self::Refund,
            'dispute', 'dispute_reversal', 'charge_failure' => self::Reversal,
            'payout', 'payout_reversal' => self::Payout,
            'fee', 'network_cost', 'tax' => self::Fee,
            default => self::Other,
        };
    }

    public function belongsToOrder(): bool
    {
        return \in_array($this, [self::Payment, self::Refund, self::Reversal], true);
    }
}
