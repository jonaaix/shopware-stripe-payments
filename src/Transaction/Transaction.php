<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

use Aaix\StripePayments\Payment\MethodLabel;

final readonly class Transaction
{
    private function __construct(
        public string $ref,
        public TransactionKind $kind,
        public int $amount,
        public int $fee,
        public int $net,
        public string $currency,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $availableOn,
        public ?string $description,
        public ?string $intentRef,
        public ?string $payoutRef,
        public ?string $methodType,
        public ?string $methodLabel,
        public ?string $orderNumber,
        public ?string $orderId,
    ) {
    }

    /**
     * @param array<string, mixed> $balanceTransaction with `source` and `source.charge` expanded
     */
    public static function fromStripe(array $balanceTransaction): self
    {
        $source = \is_array($balanceTransaction['source'] ?? null) ? $balanceTransaction['source'] : [];
        $charge = ($source['object'] ?? null) === 'charge' ? $source : (\is_array($source['charge'] ?? null) ? $source['charge'] : []);
        $intentRef = $charge['payment_intent'] ?? $source['payment_intent'] ?? null;
        $details = $charge['payment_method_details'] ?? [];

        return new self(
            $balanceTransaction['id'],
            TransactionKind::fromReportingCategory($balanceTransaction['reporting_category']),
            $balanceTransaction['amount'],
            $balanceTransaction['fee'],
            $balanceTransaction['net'],
            strtoupper($balanceTransaction['currency']),
            new \DateTimeImmutable('@' . $balanceTransaction['created']),
            new \DateTimeImmutable('@' . $balanceTransaction['available_on']),
            $charge['description'] ?? $balanceTransaction['description'] ?? null,
            \is_string($intentRef) ? $intentRef : null,
            ($source['object'] ?? null) === 'payout' ? $source['id'] : null,
            $details['type'] ?? null,
            MethodLabel::fromDetails($details),
            $charge['metadata']['order_number'] ?? null,
            null,
        );
    }

    public function lacksOrder(): bool
    {
        return $this->orderNumber === null && $this->kind->belongsToOrder();
    }

    public function withOrder(string $orderId, string $orderNumber): self
    {
        return new self(...[...get_object_vars($this), 'orderId' => $orderId, 'orderNumber' => $orderNumber]);
    }
}
