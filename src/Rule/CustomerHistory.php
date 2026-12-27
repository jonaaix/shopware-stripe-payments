<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;

final readonly class CustomerHistory
{
    /**
     * @param list<Payment> $payments
     */
    public function __construct(private array $payments = [])
    {
    }

    public function withoutOrder(string $orderId): self
    {
        return new self(array_values(array_filter($this->payments, static fn (Payment $payment) => $payment->orderId !== $orderId)));
    }

    public function disputes(): int
    {
        return \count(array_filter($this->payments, static fn (Payment $payment) => $payment->hasOpenDispute()));
    }

    public function successes(): int
    {
        return \count(array_filter(
            $this->payments,
            static fn (Payment $payment) => $payment->status === PaymentStatus::Succeeded && !$payment->isFullyRefunded() && !$payment->hasOpenDispute(),
        ));
    }

    public function declinesSince(\DateTimeImmutable $time): int
    {
        return \count(array_filter(
            $this->payments,
            static fn (Payment $payment) => self::wasDeclined($payment) && $payment->createdAt >= $time,
        ));
    }

    private static function wasDeclined(Payment $payment): bool
    {
        $reason = DeclineReason::of($payment->failureReason);

        return $reason !== null && $reason !== DeclineReason::NotCompleted && !$payment->status->isCommitted();
    }
}
