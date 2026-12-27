<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

final readonly class TransactionPage
{
    /**
     * @param list<Transaction> $transactions newest first
     */
    public function __construct(public array $transactions, public ?string $nextCursor)
    {
    }
}
