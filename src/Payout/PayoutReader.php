<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Transaction\OrderMatcher;
use Aaix\StripePayments\Transaction\Period;
use Aaix\StripePayments\Transaction\Transaction;
use Aaix\StripePayments\Transaction\TransactionException;
use Aaix\StripePayments\Transaction\TransactionKind;

final readonly class PayoutReader
{
    private const PAGE_SIZE = 100;
    private const DAYS_PER_QUERY = 4;
    private const LATER_PAYOUTS_PER_ROUND = 6;
    // Covers a monthly payout schedule including the days Stripe holds the money back.
    private const DAYS_UNTIL_PAID_OUT = 45;

    public function __construct(private StripeClientFactory $clients, private OrderMatcher $orders)
    {
    }

    public function read(Account $account, BookingPeriod $period): PeriodPayouts
    {
        try {
            $client = $this->clients->forAccount($account);
            $transactions = $this->transactions($client, $period->days);
            $statements = $this->statements($client, $period, $transactions);
        } catch (StripeException $e) {
            throw TransactionException::unreadable($e->getMessage());
        }

        return $this->withOrders($period, $statements, $transactions);
    }

    /**
     * @return array<string, Transaction> by reference, newest first
     */
    private function transactions(StripeClient $client, Period $period): array
    {
        $found = $this->readAll($client, array_map(static fn (Period $part) => ['created' => $part->toStripe()], $period->split(self::DAYS_PER_QUERY)));

        return array_merge(...array_reverse($found));
    }

    /**
     * @param array<string, Transaction> $transactions
     *
     * @return list<PayoutStatement> newest first
     */
    private function statements(StripeClient $client, BookingPeriod $period, array $transactions): array
    {
        $payouts = $this->payouts($client, $period->days);
        $isInPeriod = static fn (Payout $payout) => $period->contains($payout->createdAt);
        $statements = $this->breakDown($client, array_values(array_filter($payouts, $isInPeriod)));

        $open = array_filter($transactions, static fn (Transaction $transaction) => $transaction->kind !== TransactionKind::Payout);
        $open = array_diff_key($open, ...array_column($statements, 'transactions'));
        foreach (array_chunk(array_filter($payouts, static fn (Payout $payout) => !$isInPeriod($payout)), self::LATER_PAYOUTS_PER_ROUND) as $later) {
            if ($open === []) {
                break;
            }
            foreach ($this->breakDown($client, $later) as $statement) {
                if (array_intersect_key($open, $statement['transactions']) !== []) {
                    $statements[] = $statement;
                    $open = array_diff_key($open, $statement['transactions']);
                }
            }
        }

        return array_reverse(array_map(static fn (array $statement) => new PayoutStatement($statement['payout'], array_values($statement['transactions'])), $statements));
    }

    /**
     * @return list<Payout> oldest first
     */
    private function payouts(StripeClient $client, Period $period): array
    {
        $created = ['gte' => $period->toStripe()['gte'], 'lt' => $period->lastDay->modify('+' . self::DAYS_UNTIL_PAID_OUT . ' days')->getTimestamp()];
        $payouts = [];
        $cursor = null;
        do {
            $page = $client->get('payouts', array_filter(['created' => $created, 'limit' => self::PAGE_SIZE, 'starting_after' => $cursor]));
            $payouts = [...$payouts, ...array_map(Payout::fromStripe(...), $page['data'])];
            $cursor = $page['has_more'] ? end($payouts)->ref : null;
        } while ($cursor !== null);

        return array_reverse($payouts);
    }

    /**
     * @param list<Payout> $payouts
     *
     * @return list<array{payout: Payout, transactions: array<string, Transaction>}>
     */
    private function breakDown(StripeClient $client, array $payouts): array
    {
        // Stripe only tells what automatic payouts are made of, and only once it has finished assigning them.
        $known = array_filter($payouts, static fn (Payout $payout) => $payout->isAutomatic && $payout->isReconciled);
        $found = $this->readAll($client, array_map(static fn (Payout $payout) => ['payout' => $payout->ref], $known));

        return array_map(static fn (int $index, Payout $payout) => [
            'payout' => $payout,
            'transactions' => array_filter($found[$index] ?? [], static fn (Transaction $transaction) => $transaction->payoutRef !== $payout->ref),
        ], array_keys($payouts), $payouts);
    }

    /**
     * @param array<int, array<string, mixed>> $queries
     *
     * @return array<int, array<string, Transaction>> by the key of the query and the reference
     */
    private function readAll(StripeClient $client, array $queries): array
    {
        $found = array_map(static fn () => [], $queries);
        while ($queries !== []) {
            $pages = $client->getMany('balance_transactions', array_map(
                static fn (array $query) => [...$query, 'limit' => self::PAGE_SIZE, 'expand' => ['data.source', 'data.source.charge']],
                $queries,
            ));
            foreach ($pages as $key => $page) {
                foreach ($page['data'] as $balanceTransaction) {
                    $found[$key][$balanceTransaction['id']] = Transaction::fromStripe($balanceTransaction);
                }
                if ($page['has_more']) {
                    $queries[$key]['starting_after'] = array_key_last($found[$key]);
                } else {
                    unset($queries[$key]);
                }
            }
        }

        return $found;
    }

    /**
     * @param list<PayoutStatement>      $statements
     * @param array<string, Transaction> $transactions
     */
    private function withOrders(BookingPeriod $period, array $statements, array $transactions): PeriodPayouts
    {
        $all = $transactions;
        foreach ($statements as $statement) {
            $all += array_column($statement->transactions, null, 'ref');
        }
        $matched = array_column($this->orders->match(array_values($all)), null, 'ref');
        $match = static fn (Transaction $transaction) => $matched[$transaction->ref];

        return new PeriodPayouts(
            $period,
            array_map(static fn (PayoutStatement $statement) => new PayoutStatement($statement->payout, array_map($match, $statement->transactions)), $statements),
            array_map($match, array_values($transactions)),
        );
    }
}
