<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final readonly class Payment
{
    public function __construct(
        public string $id,
        public string $accountId,
        public string $orderId,
        public string $orderTransactionId,
        public ?string $intentRef,
        public string $methodType,
        public ?string $methodLabel,
        public PaymentStatus $status,
        public string $currency,
        public int $amount,
        public int $amountReceived,
        public int $amountRefunded,
        public ?int $fee,
        public ?int $net,
        public ?string $settlementCurrency,
        public ?string $riskLevel,
        public ?string $disputeStatus,
        public ?string $failureReason,
        public ?NextStep $nextStep,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public function isFullyRefunded(): bool
    {
        return $this->amountReceived > 0 && $this->amountRefunded >= $this->amountReceived;
    }

    public function coversOrder(): bool
    {
        return $this->status->isCommitted() && !$this->isFullyRefunded();
    }

    public function hasOpenDispute(): bool
    {
        return $this->disputeStatus !== null && !\in_array($this->disputeStatus, ['won', 'warning_closed', 'prevented'], true);
    }
}
