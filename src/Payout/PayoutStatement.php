<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

use Aaix\StripePayments\Transaction\Transaction;

final readonly class PayoutStatement
{
    /**
     * @param list<Transaction> $transactions what the payout is made of, newest first; empty when Stripe does not tell
     */
    public function __construct(public Payout $payout, public array $transactions)
    {
    }

    public function state(): PayoutState
    {
        return match (true) {
            $this->payout->hasFailed => PayoutState::Failed,
            !$this->payout->isAutomatic => PayoutState::Manual,
            !$this->payout->isReconciled => PayoutState::Reconciling,
            array_sum(array_column($this->transactions, 'net')) !== $this->payout->amount => PayoutState::Unbalanced,
            $this->countWithoutOrder() > 0 => PayoutState::MissingOrder,
            default => PayoutState::Complete,
        };
    }

    public function countWithoutOrder(): int
    {
        return \count(array_filter($this->transactions, static fn (Transaction $transaction) => $transaction->lacksOrder()));
    }
}
