<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Api\StripeException;

final readonly class TransactionReader
{
    private const BATCH_SIZE = 100;
    private const MIN_MATCHES = 50;
    private const MAX_BATCHES = 5;

    public function __construct(private StripeClientFactory $clients, private OrderMatcher $orders)
    {
    }

    public function page(Account $account, Period $period, ?TransactionKind $kind = null, ?string $cursor = null): TransactionPage
    {
        // Stripe cannot filter by kind, so a filtered page may hold few or no transactions and still have a next cursor.
        $matches = [];
        $batches = 0;
        do {
            $batch = $this->batch($account, $period, $cursor);
            $transactions = array_map(Transaction::fromStripe(...), $batch['data']);
            $cursor = $batch['has_more'] ? end($transactions)->ref : null;
            $matches = [...$matches, ...array_filter($transactions, static fn (Transaction $transaction) => $kind === null || $transaction->kind === $kind)];
        } while ($cursor !== null && \count($matches) < self::MIN_MATCHES && ++$batches < self::MAX_BATCHES);

        return new TransactionPage($this->orders->match($matches), $cursor);
    }

    /**
     * @return array{data: list<array<string, mixed>>, has_more: bool}
     */
    private function batch(Account $account, Period $period, ?string $cursor): array
    {
        try {
            return $this->clients->forAccount($account)->get('balance_transactions', array_filter([
                'created' => $period->toStripe(),
                'limit' => self::BATCH_SIZE,
                'starting_after' => $cursor,
                'expand' => ['data.source', 'data.source.charge'],
            ]));
        } catch (StripeException $e) {
            throw TransactionException::unreadable($e->getMessage());
        }
    }
}
