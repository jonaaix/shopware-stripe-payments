<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Webhook;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Aaix\StripePayments\Webhook\EventPaymentResolver;
use Aaix\StripePayments\Webhook\MissedEventReader;
use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class MissedEventReaderTest extends TestCase
{
    private const READ_UNTIL = '2026-12-27 10:00:00.000';

    /**
     * @var array<int, array{request: Request}>
     */
    private array $history = [];

    /**
     * @var list<array<string, mixed>>
     */
    private array $updates = [];

    public function testReadsEveryPageSinceTheLastRunAndRemembersTheTime(): void
    {
        $this->catchUp(
            new Response(200, [], '{"data":[{"id":"evt_2","data":{"object":{"object":"charge","payment_intent":"pi_other"}}}],"has_more":true}'),
            new Response(200, [], '{"data":[{"id":"evt_1","data":{"object":{"object":"refund","payment_intent":null}}}],"has_more":false}'),
        );

        self::assertCount(2, $this->history);
        parse_str($this->history[1]['request']->getUri()->getQuery(), $query);
        self::assertSame((string) (new \DateTimeImmutable('2026-12-27 09:55:00 UTC'))->getTimestamp(), $query['created']['gte']);
        self::assertSame('evt_2', $query['starting_after']);
        self::assertContains('charge.refunded', $query['types']);
        self::assertSame([['events_read_until' => '2026-12-27 10:05:00.000']], $this->updates);
    }

    public function testReadsTheSameTimeAgainAfterAnError(): void
    {
        $this->catchUp(new Response(401, [], '{"error":{"message":"Invalid API Key"}}'));

        self::assertSame([], $this->updates);
    }

    private function catchUp(Response ...$answers): void
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(Middleware::history($this->history));
        $cipher = new SecretCipher('secret');
        $clients = new StripeClientFactory($cipher, new Client(['handler' => $stack]));

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([self::accountRow($cipher)]);
        $connection->method('fetchAssociative')->willReturn(false);
        $connection->method('fetchOne')->willReturn(self::READ_UNTIL);
        $connection->method('update')->willReturnCallback(function (string $table, array $data): int {
            $this->updates[] = $data;

            return 1;
        });

        $accounts = new AccountRepository($connection);
        $payments = new PaymentRepository($connection);
        $states = new TransactionStateUpdater($this->createStub(OrderTransactionStateHandler::class), $connection, new NullLogger());
        $synchronizer = new PaymentSynchronizer($payments, $accounts, $clients, $states, new LockFactory(new InMemoryStore()));

        (new MissedEventReader($accounts, $clients, new EventPaymentResolver($payments), $synchronizer, $payments, new NullLogger()))
            ->catchUp(new \DateTimeImmutable('2026-12-27 10:05:00 UTC'), Context::createCLIContext());
    }

    /**
     * @return array<string, mixed>
     */
    private static function accountRow(SecretCipher $cipher): array
    {
        return [
            'id' => Uuid::randomBytes(),
            'name' => 'Test',
            'account_ref' => null,
            'livemode' => 0,
            'publishable_key' => 'pk_test_1',
            'secret_key' => $cipher->encrypt('sk_test_1'),
            'secret_key_hint' => 'st_1',
            'webhook_ref' => null,
            'webhook_secret' => null,
            'available_methods' => '[]',
            'synced_at' => null,
        ];
    }
}
