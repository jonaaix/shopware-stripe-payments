<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Transaction;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Transaction\OrderMatcher;
use Aaix\StripePayments\Transaction\Period;
use Aaix\StripePayments\Transaction\Transaction;
use Aaix\StripePayments\Transaction\TransactionException;
use Aaix\StripePayments\Transaction\TransactionKind;
use Aaix\StripePayments\Transaction\TransactionPage;
use Aaix\StripePayments\Transaction\TransactionReader;
use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TransactionReaderTest extends TestCase
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private array $requests = [];

    public function testReadsOnUntilAFilteredPageIsWorthShowing(): void
    {
        $page = $this->read([
            self::batch(true, self::balanceTransaction('txn_1'), self::balanceTransaction('txn_2')),
            self::batch(true, self::balanceTransaction('txn_3', ['reporting_category' => 'refund'])),
            self::batch(false, self::balanceTransaction('txn_4')),
        ], TransactionKind::Refund);

        self::assertSame(['txn_3'], array_column($page->transactions, 'ref'));
        self::assertNull($page->nextCursor);
        self::assertStringContainsString('starting_after=txn_2', $this->requests[1]['request']->getUri()->getQuery());
        self::assertStringContainsString('starting_after=txn_3', $this->requests[2]['request']->getUri()->getQuery());
    }

    public function testStopsAfterSomeBatchesAndTellsWhereToContinue(): void
    {
        $batches = array_map(static fn (int $number) => self::batch(true, self::balanceTransaction('txn_' . $number)), range(1, 6));
        $page = $this->read($batches, TransactionKind::Payout);

        self::assertSame([], $page->transactions);
        self::assertSame('txn_5', $page->nextCursor);
    }

    public function testReportsWhatStripeRejects(): void
    {
        $this->expectException(TransactionException::class);
        $this->read([new Response(401, [], '{"error":{"message":"Invalid API Key provided"}}')]);
    }

    public function testLinksTheOrderOfAPayment(): void
    {
        $order = ['id' => 'a1', 'number' => 'SP1'];
        $page = $this->read([self::batch(false, self::balanceTransaction('txn_1'))], orders: ['pi_1' => $order]);

        self::assertSame('a1', $page->transactions[0]->orderId);
        self::assertSame('SP1', $page->transactions[0]->orderNumber);
    }

    public function testLinksAnOrderThatIsOnlyMentioned(): void
    {
        $transaction = self::balanceTransaction('txn_1', charge: ['description' => 'Order SP1 at the shop']);
        $page = $this->read([self::batch(false, $transaction)], orders: ['SP1' => ['id' => 'a1', 'number' => 'SP1']]);

        self::assertSame('a1', $page->transactions[0]->orderId);
    }

    public function testNeverLinksTheOrderOfAnotherShop(): void
    {
        $transaction = self::balanceTransaction('txn_1', charge: ['description' => 'SP1', 'metadata' => ['order_number' => 'SP1']]);
        $page = $this->read([self::batch(false, $transaction)], orders: ['SP1' => ['id' => 'a1', 'number' => 'SP1']]);

        self::assertNull($page->transactions[0]->orderId);
        self::assertSame('SP1', $page->transactions[0]->orderNumber);
    }

    public function testReadsARefundThroughItsCharge(): void
    {
        $transaction = Transaction::fromStripe([
            ...self::balanceTransaction('txn_1', ['reporting_category' => 'refund', 'amount' => -500]),
            'source' => ['object' => 'refund', 'id' => 're_1', 'payment_intent' => 'pi_1', 'charge' => self::charge()],
        ]);

        self::assertSame(TransactionKind::Refund, $transaction->kind);
        self::assertSame('pi_1', $transaction->intentRef);
        self::assertSame('Visa •••• 4242', $transaction->methodLabel);
        self::assertSame(-500, $transaction->amount);
    }

    public function testReadsAPayoutWithoutAPayment(): void
    {
        $transaction = Transaction::fromStripe([
            ...self::balanceTransaction('txn_1', ['reporting_category' => 'payout']),
            'source' => ['object' => 'payout', 'id' => 'po_1'],
        ]);

        self::assertSame('po_1', $transaction->payoutRef);
        self::assertNull($transaction->intentRef);
        self::assertNull($transaction->methodType);
    }

    public function testCoversTheLastDayInTheTimeZoneOfTheUser(): void
    {
        $period = Period::fromDays('2026-10-24', '2026-10-25', 'Europe/Berlin')->toStripe();

        self::assertSame((new \DateTimeImmutable('2026-10-23T22:00:00Z'))->getTimestamp(), $period['gte']);
        self::assertSame((new \DateTimeImmutable('2026-10-25T23:00:00Z'))->getTimestamp(), $period['lt']);
    }

    #[DataProvider('invalidPeriods')]
    public function testRejectsAnInvalidPeriod(string $from, string $to, string $timezone): void
    {
        $this->expectException(TransactionException::class);
        Period::fromDays($from, $to, $timezone);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidPeriods(): iterable
    {
        yield 'missing day' => ['', '2026-12-27', 'UTC'];
        yield 'impossible day' => ['2026-02-30', '2026-12-27', 'UTC'];
        yield 'wrong order' => ['2026-12-27', '2026-12-26', 'UTC'];
        yield 'unknown time zone' => ['2026-12-26', '2026-12-27', 'Mars/Base'];
    }

    /**
     * @param list<Response>                                  $responses
     * @param array<string, array{id: string, number: string}> $orders by intent or order number
     */
    private function read(array $responses, ?TransactionKind $kind = null, array $orders = []): TransactionPage
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->requests));
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociativeIndexed')->willReturnCallback(
            static fn (string $sql, array $params) => array_intersect_key($orders, array_flip($params['references'])),
        );
        $cipher = new SecretCipher('secret');
        $account = new Account('a', 'Shop', null, false, 'pk_test_1', $cipher->encrypt('sk_test_1'), '', null, null, [], null);

        return (new TransactionReader(new StripeClientFactory($cipher, new Client(['handler' => $stack])), new OrderMatcher($connection)))
            ->page($account, Period::fromDays('2026-12-01', '2026-12-27', 'UTC'), $kind);
    }

    /**
     * @param array<string, mixed> ...$transactions
     */
    private static function batch(bool $hasMore, array ...$transactions): Response
    {
        return new Response(200, [], json_encode(['data' => $transactions, 'has_more' => $hasMore], \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $changes
     * @param array<string, mixed> $charge
     *
     * @return array<string, mixed>
     */
    private static function balanceTransaction(string $ref, array $changes = [], array $charge = []): array
    {
        return [
            'id' => $ref,
            'reporting_category' => 'charge',
            'amount' => 1000,
            'fee' => 40,
            'net' => 960,
            'currency' => 'eur',
            'created' => 1798300000,
            'available_on' => 1798700000,
            'description' => null,
            'source' => [...self::charge(), ...$charge],
            ...$changes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function charge(): array
    {
        return [
            'object' => 'charge',
            'id' => 'ch_1',
            'payment_intent' => 'pi_1',
            'metadata' => [],
            'payment_method_details' => ['type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']],
        ];
    }
}
