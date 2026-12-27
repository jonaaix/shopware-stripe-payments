<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payout;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Payout\BookingMonth;
use Aaix\StripePayments\Payout\MonthlyPayouts;
use Aaix\StripePayments\Payout\PayoutReader;
use Aaix\StripePayments\Payout\PayoutState;
use Aaix\StripePayments\Tests\StripeSamples as Sample;
use Aaix\StripePayments\Transaction\OrderMatcher;
use Aaix\StripePayments\Transaction\TransactionException;
use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class PayoutReaderTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $askedPayouts = [];

    public function testBreaksAPayoutDownIntoItsOrders(): void
    {
        $payouts = $this->read(
            [Sample::payout('po_1', '2026-12-24T01:00:00Z', 40374)],
            ['po_1' => [
                Sample::payoutTransaction('po_1', '2026-12-24T01:00:00Z', 40374),
                Sample::transaction('a', '2026-12-22T10:00:00Z', 'charge', 14890, 248, 'SP1'),
                Sample::transaction('b', '2026-12-22T09:00:00Z', 'charge', 31200, 968, 'SP2'),
                Sample::transaction('c', '2026-12-21T09:00:00Z', 'refund', -4500, 0, 'SP3'),
            ]],
        );

        self::assertCount(1, $payouts->statements);
        self::assertSame(PayoutState::Complete, $payouts->statements[0]->state());
        self::assertSame(['SP1', 'SP2', 'SP3'], array_column($payouts->statements[0]->transactions, 'orderNumber'));
        self::assertCount(4, $payouts->transactions);
        self::assertSame([], $payouts->withoutPayout());
        self::assertSame(['po_1'], array_unique(array_map(static fn ($transaction) => $payouts->payoutOf($transaction)?->ref, $payouts->transactions)));
    }

    public function testFindsThePayoutOfTheNextMonth(): void
    {
        $payouts = $this->read(
            [
                Sample::payout('po_jan', '2027-01-03T01:00:00Z', 960),
                Sample::payout('po_later', '2027-01-04T01:00:00Z', 500),
                Sample::payout('po_dec', '2026-12-01T01:00:00Z', 480),
            ],
            [
                'po_jan' => [Sample::transaction('dec', '2026-12-31T20:00:00Z', 'charge', 1000, 40, 'SP1')],
                'po_later' => [Sample::transaction('jan', '2027-01-02T20:00:00Z', 'charge', 500, 0, 'SP2')],
                'po_dec' => [Sample::transaction('nov', '2026-11-28T20:00:00Z', 'charge', 500, 20, 'SP3')],
            ],
        );

        self::assertSame(['po_jan', 'po_dec'], array_map(static fn ($statement) => $statement->payout->ref, $payouts->statements));
        self::assertSame(['dec'], array_column($payouts->transactions, 'ref'));
        self::assertSame('po_jan', $payouts->payoutOf($payouts->transactions[0])?->ref);
    }

    public function testTellsWhatIsNotPaidOutYet(): void
    {
        $payouts = $this->read([], [], [
            Sample::transaction('a', '2026-12-26T10:00:00Z', 'charge', 1000, 40, 'SP1'),
            Sample::transaction('b', '2026-12-25T10:00:00Z', 'fee', -1500),
        ]);

        self::assertSame([], $payouts->statements);
        self::assertSame(['a', 'b'], array_column($payouts->withoutPayout(), 'ref'));
    }

    public function testKeepsAManualPayoutApart(): void
    {
        $payouts = $this->read(
            [
                Sample::payout('po_auto', '2026-12-08T01:00:00Z', 5000),
                Sample::payout('po_hand', '2026-12-06T16:00:00Z', 90000, ['automatic' => false, 'reconciliation_status' => 'not_applicable']),
            ],
            ['po_auto' => [
                Sample::payoutTransaction('po_auto', '2026-12-08T01:00:00Z', 5000),
                Sample::payoutTransaction('po_hand', '2026-12-06T16:00:00Z', 90000),
                Sample::transaction('a', '2026-12-03T10:00:00Z', 'charge', 96000, 1000, 'SP1'),
            ]],
        );
        [$automatic, $manual] = $payouts->statements;

        self::assertSame(['po_auto'], $this->askedPayouts);
        self::assertSame(PayoutState::Complete, $automatic->state());
        self::assertSame(PayoutState::Manual, $manual->state());
        self::assertSame([], $manual->transactions);
        $byRef = array_column($payouts->transactions, null, 'ref');
        self::assertSame('po_hand', $payouts->payoutOf($byRef['txn_po_hand'])?->ref);
    }

    public function testWaitsUntilStripeHasAssignedThePayout(): void
    {
        $payouts = $this->read(
            [Sample::payout('po_1', '2026-12-24T01:00:00Z', 960, ['reconciliation_status' => 'in_progress'])],
            [],
            [Sample::transaction('a', '2026-12-22T10:00:00Z', 'charge', 1000, 40, 'SP1')],
        );

        self::assertSame(PayoutState::Reconciling, $payouts->statements[0]->state());
        self::assertSame(['a'], array_column($payouts->withoutPayout(), 'ref'));
    }

    /**
     * @param array<string, mixed> $payout
     */
    #[DataProvider('conspicuousPayouts')]
    public function testReportsAPayoutThatNeedsALook(array $payout, ?string $order, PayoutState $expected): void
    {
        $payouts = $this->read([$payout], ['po_1' => [Sample::transaction('a', '2026-12-22T10:00:00Z', 'charge', 1000, 40, $order)]]);

        self::assertSame($expected, $payouts->statements[0]->state());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null, PayoutState}>
     */
    public static function conspicuousPayouts(): iterable
    {
        $time = '2026-12-24T01:00:00Z';

        yield 'a payment without an order' => [Sample::payout('po_1', $time, 960), null, PayoutState::MissingOrder];
        yield 'a sum that does not match' => [Sample::payout('po_1', $time, 961), 'SP1', PayoutState::Unbalanced];
        yield 'a bank that refused' => [Sample::payout('po_1', $time, 960, ['status' => 'failed']), 'SP1', PayoutState::Failed];
    }

    public function testReadsEveryPageOnce(): void
    {
        $transactions = array_map(
            static fn (int $number) => Sample::transaction('t' . $number, '2026-12-10T10:00:00Z', 'charge', 100, 0, 'SP1'),
            range(1, 7),
        );
        $payouts = $this->read([Sample::payout('po_1', '2026-12-12T01:00:00Z', 700)], ['po_1' => $transactions], pageSize: 3);

        self::assertCount(7, $payouts->transactions);
        self::assertSame(PayoutState::Complete, $payouts->statements[0]->state());
    }

    public function testRejectsAnInvalidMonth(): void
    {
        $this->expectException(TransactionException::class);
        BookingMonth::fromString('2026-13');
    }

    /**
     * @param list<array<string, mixed>>                $payouts       newest first
     * @param array<string, list<array<string, mixed>>> $contents      transactions by payout
     * @param list<array<string, mixed>>                $withoutPayout
     */
    private function read(array $payouts, array $contents, array $withoutPayout = [], int $pageSize = 100): MonthlyPayouts
    {
        $all = array_values(array_column(array_merge($withoutPayout, ...array_values($contents)), null, 'id'));
        $stripe = function (RequestInterface $request) use ($payouts, $contents, $all, $pageSize): PromiseInterface {
            parse_str($request->getUri()->getQuery(), $query);
            $isInPeriod = static fn (array $item) => !isset($query['created']) || ($item['created'] >= $query['created']['gte'] && $item['created'] < $query['created']['lt']);
            if (isset($query['payout'])) {
                $this->askedPayouts = array_values(array_unique([...$this->askedPayouts, $query['payout']]));
            }
            $items = array_values(array_filter(match (true) {
                str_ends_with($request->getUri()->getPath(), '/payouts') => $payouts,
                isset($query['payout']) => $contents[$query['payout']],
                default => $all,
            }, $isInPeriod));
            $offset = isset($query['starting_after']) ? array_search($query['starting_after'], array_column($items, 'id'), true) + 1 : 0;

            return Create::promiseFor(Sample::page(\count($items) > $offset + $pageSize, ...\array_slice($items, $offset, $pageSize)));
        };
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociativeIndexed')->willReturnCallback(static fn (string $sql, array $params) => array_filter(
            ['SP1' => ['id' => 'a1', 'number' => 'SP1'], 'SP2' => ['id' => 'a2', 'number' => 'SP2'], 'SP3' => ['id' => 'a3', 'number' => 'SP3']],
            static fn (array $order) => \in_array($order['number'], $params['references'], true),
        ));
        $cipher = new SecretCipher('secret');
        $account = new Account('a', 'Shop', null, false, 'pk_test_1', $cipher->encrypt('sk_test_1'), '', null, null, [], null);

        return (new PayoutReader(new StripeClientFactory($cipher, new Client(['handler' => $stripe])), new OrderMatcher($connection)))
            ->month($account, BookingMonth::fromString('2026-12'));
    }
}
