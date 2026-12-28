<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final readonly class Payment
{
    private const METHODS_WITHOUT_REFUNDS = ['boleto', 'oxxo'];
    private const CLOSED_DISPUTES = ['won', 'warning_closed', 'prevented'];
    private const INQUIRIES = ['warning_needs_response', 'warning_under_review'];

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
        public PaymentSource $source = new PaymentSource(),
        public ?string $customerRef = null,
        public int $surplus = 0,
    ) {
    }

    public function staysPayable(): bool
    {
        // The bank details stay valid, and Stripe sets money for a cancelled payment aside without telling the shop.
        return $this->methodType === 'customer_balance';
    }

    public function isFullyRefunded(): bool
    {
        return $this->amountReceived > 0 && $this->amountRefunded >= $this->amountReceived;
    }

    public function holdsMoney(): bool
    {
        return $this->status->isCommitted() && !$this->isFullyRefunded() && $this->disputeStatus !== 'lost';
    }

    public function refundable(): int
    {
        if ($this->status !== PaymentStatus::Succeeded || $this->hasOpenDispute() || \in_array($this->methodType, self::METHODS_WITHOUT_REFUNDS, true)) {
            return 0;
        }

        return max(0, $this->amountReceived - $this->amountRefunded);
    }

    public function claimOn(int $amountDue): PaymentClaim
    {
        $amount = $this->status === PaymentStatus::Succeeded ? $this->amountReceived : $this->amount;

        return match (true) {
            $this->status === PaymentStatus::Created => PaymentClaim::BeingChecked,
            $this->status->isOpen() => $this->amountReceived > 0 ? PaymentClaim::NeedsReview : PaymentClaim::None,
            !$this->holdsMoney() => PaymentClaim::None,
            $this->hasOpenDispute(), $amount - $this->amountRefunded < $amountDue => PaymentClaim::NeedsReview,
            default => PaymentClaim::Covers,
        };
    }

    public function hasOpenDispute(): bool
    {
        return $this->disputeStatus !== null && !$this->hasInquiry() && !\in_array($this->disputeStatus, self::CLOSED_DISPUTES, true);
    }

    public function hasInquiry(): bool
    {
        return \in_array($this->disputeStatus, self::INQUIRIES, true);
    }
}
