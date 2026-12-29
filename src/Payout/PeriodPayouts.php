<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

use Aaix\StripePayments\Transaction\Transaction;
use Aaix\StripePayments\Transaction\TransactionKind;

final readonly class PeriodPayouts
{
    /**
     * @var array<string, Payout> by the reference of the payout
     */
    private array $payouts;

    /**
     * @var array<string, Payout> by the reference of the transaction
     */
    private array $payoutByTransaction;

    /**
     * @param list<PayoutStatement> $statements   payouts of the period and later ones that pay out its transactions, newest first
     * @param list<Transaction>     $transactions booked in the period, newest first
     */
    public function __construct(public BookingPeriod $period, public array $statements, public array $transactions)
    {
        $payouts = $payoutByTransaction = [];
        foreach ($statements as $statement) {
            $payouts[$statement->payout->ref] = $statement->payout;
            foreach ($statement->transactions as $transaction) {
                $payoutByTransaction[$transaction->ref] = $statement->payout;
            }
        }
        $this->payouts = $payouts;
        $this->payoutByTransaction = $payoutByTransaction;
    }

    public function payoutOf(Transaction $transaction): ?Payout
    {
        return $this->payouts[$transaction->payoutRef ?? ''] ?? $this->payoutByTransaction[$transaction->ref] ?? null;
    }

    /**
     * @return list<Transaction>
     */
    public function withoutPayout(): array
    {
        return array_values(array_filter(
            $this->transactions,
            fn (Transaction $transaction) => $transaction->kind !== TransactionKind::Payout && $this->payoutOf($transaction) === null,
        ));
    }
}
