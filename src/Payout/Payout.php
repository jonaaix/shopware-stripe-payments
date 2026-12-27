<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

final readonly class Payout
{
    private function __construct(
        public string $ref,
        public int $amount,
        public string $currency,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $arrivalDay,
        public bool $isAutomatic,
        public bool $isReconciled,
        public bool $hasFailed,
    ) {
    }

    /**
     * @param array<string, mixed> $payout
     */
    public static function fromStripe(array $payout): self
    {
        return new self(
            $payout['id'],
            $payout['amount'],
            strtoupper($payout['currency']),
            new \DateTimeImmutable('@' . $payout['created']),
            // Stripe gives the arrival as midnight UTC, so it must not be moved to another time zone.
            new \DateTimeImmutable('@' . $payout['arrival_date']),
            $payout['automatic'],
            $payout['reconciliation_status'] === 'completed',
            \in_array($payout['status'], ['failed', 'canceled'], true),
        );
    }
}
