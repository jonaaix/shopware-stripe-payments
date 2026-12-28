<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Aaix\StripePayments\Webhook\EventPaymentResolver;
use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class PaymentSynchronizerTest extends TestCase
{
    private const ACCOUNT = '01a0b45ef3e373739f6c818372f6a4f8';

    /**
     * @param array<string, int>|null $balance
     */
    #[DataProvider('balances')]
    public function testReadsMoneyThatBelongsToNoPayment(int $expected, int $unreadAnswers, string $method, string $status, ?array $balance, int $known = 0): void
    {
        $answers = new MockHandler([
            new Response(200, [], json_encode(['id' => 'pi_1', 'status' => $status, 'amount' => 1000, 'amount_received' => 1000, 'customer' => 'cus_1'], \JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode(['object' => 'cash_balance', 'available' => $balance], \JSON_THROW_ON_ERROR)),
        ]);
        $connection = $this->connection(self::row($method, $known));
        $payments = new PaymentRepository($connection);
        $cipher = new SecretCipher('secret');
        $synchronizer = new PaymentSynchronizer(
            $payments,
            new AccountRepository($connection),
            new StripeClientFactory($cipher, new Client(['handler' => HandlerStack::create($answers)])),
            new TransactionStateUpdater($this->createStub(OrderTransactionStateHandler::class), $connection, new NullLogger()),
            new LockFactory(new InMemoryStore()),
        );
        $payment = $payments->findByIntent('pi_1');
        self::assertNotNull($payment);

        self::assertSame($expected, $synchronizer->sync($payment, Context::createCLIContext())->surplus);
        self::assertCount($unreadAnswers, $answers);
    }

    /**
     * @return iterable<string, array{0: int, 1: int, 2: string, 3: string, 4: array<string, int>|null, 5?: int}>
     */
    public static function balances(): iterable
    {
        yield 'transferred too much' => [500, 0, 'customer_balance', 'succeeded', ['eur' => 500]];
        yield 'transferred for a cancelled payment' => [1000, 0, 'customer_balance', 'canceled', ['eur' => 1000]];
        yield 'transferred the right amount' => [0, 0, 'customer_balance', 'succeeded', null];
        yield 'returned to the customer' => [0, 0, 'customer_balance', 'succeeded', ['eur' => 0], 500];
        yield 'other currency' => [0, 0, 'customer_balance', 'succeeded', ['gbp' => 500]];
        yield 'still waiting for the transfer' => [0, 1, 'customer_balance', 'requires_action', ['eur' => 500]];
        yield 'card' => [0, 1, 'card', 'succeeded', ['eur' => 500]];
    }

    public function testFindsThePaymentOfACustomerWithMoneyLeft(): void
    {
        $connection = $this->connection(self::row('customer_balance', 0));
        $account = (new AccountRepository($connection))->get(self::ACCOUNT);
        $resolver = new EventPaymentResolver(new PaymentRepository($connection));
        $event = static fn (string $object, string $customer) => ['data' => ['object' => ['object' => $object, 'customer' => $customer]]];

        self::assertSame('pi_1', $resolver->resolve($account, $event('customer_cash_balance_transaction', 'cus_1'))?->intentRef);
        self::assertNull($resolver->resolve($account, $event('customer_cash_balance_transaction', 'cus_2')));
        self::assertNull($resolver->resolve($account, $event('charge', 'cus_1')));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function connection(array $row): Connection
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(static function (string $sql, array $values) use (&$row): array|false {
            return match (true) {
                str_contains($sql, 'aaix_stripe_account') => self::accountRow(),
                str_contains($sql, 'customer_ref = ?') => $values[0] === $row['customer_ref'] ? $row : false,
                default => $row,
            };
        });
        $connection->method('fetchAllAssociative')->willReturnCallback(static function (string $sql) use (&$row): array {
            return [str_contains($sql, 'aaix_stripe_account') ? self::accountRow() : $row];
        });
        $connection->method('fetchOne')->willReturn(false);
        $connection->method('update')->willReturnCallback(static function (string $table, array $changes) use (&$row): int {
            $row = [...$row, ...$changes];

            return 1;
        });

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $method, int $surplus): array
    {
        return [
            'id' => Uuid::randomBytes(), 'account_id' => Uuid::fromHexToBytes(self::ACCOUNT), 'order_id' => Uuid::randomBytes(), 'order_transaction_id' => Uuid::randomBytes(),
            'payment_intent_ref' => 'pi_1', 'method_type' => $method, 'method_label' => null, 'status' => 'requires_action', 'currency' => 'EUR',
            'amount' => 1000, 'amount_received' => 0, 'amount_refunded' => 0, 'fee' => null, 'net' => null, 'settlement_currency' => null, 'risk_level' => null,
            'dispute_status' => null, 'failure_reason' => null, 'next_step' => null, 'card_brand' => null, 'card_funding' => null, 'source_country' => null, 'wallet' => null,
            'is_authenticated' => 0, 'customer_ref' => 'cus_1', 'amount_surplus' => $surplus, 'created_at' => '2026-12-28 10:00:00.000',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function accountRow(): array
    {
        return [
            'id' => Uuid::fromHexToBytes(self::ACCOUNT), 'name' => 'Test', 'account_ref' => null, 'livemode' => 0, 'publishable_key' => 'pk_test_1',
            'secret_key' => (new SecretCipher('secret'))->encrypt('sk_test_1'), 'secret_key_hint' => 'st_1', 'webhook_ref' => null, 'webhook_secret' => null,
            'available_methods' => '[]', 'synced_at' => null,
        ];
    }
}
