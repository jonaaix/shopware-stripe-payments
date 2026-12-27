<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Refund;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Checkout\OrderLocks;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Aaix\StripePayments\Refund\RefundException;
use Aaix\StripePayments\Refund\RefundReader;
use Aaix\StripePayments\Refund\RefundReason;
use Aaix\StripePayments\Refund\RefundService;
use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class RefundServiceTest extends TestCase
{
    private const REQUEST = '01a0b45ef3e373739f6c818372f6a4f8';

    /**
     * @var list<array<string, mixed>>
     */
    private array $refunds = [];

    /**
     * @var list<array<string, mixed>>
     */
    private array $created = [];

    /**
     * @var list<string>
     */
    private array $idempotencyKeys = [];

    /**
     * @var list<string>
     */
    private array $steps = [];

    /**
     * @var array<string, mixed>
     */
    private array $row = [];

    private string $state = 'paid';
    private int $lostAnswers = 0;
    private int $failingReads = 0;

    protected function setUp(): void
    {
        $this->row = [
            'id' => Uuid::fromHexToBytes('01a0b45ef3e373739f6c818372843d4c'),
            'account_id' => Uuid::randomBytes(),
            'order_id' => Uuid::randomBytes(),
            'order_transaction_id' => Uuid::randomBytes(),
            'payment_intent_ref' => 'pi_1',
            'method_type' => 'card',
            'method_label' => null,
            'status' => 'succeeded',
            'currency' => 'EUR',
            'amount' => 1000,
            'amount_received' => 1000,
            'amount_refunded' => 0,
            'fee' => null,
            'net' => null,
            'settlement_currency' => null,
            'risk_level' => null,
            'dispute_status' => null,
            'failure_reason' => null,
            'next_step' => null,
            'card_brand' => null,
            'card_funding' => null,
            'source_country' => null,
            'wallet' => null,
            'is_authenticated' => 0,
            'created_at' => '2026-12-27 10:00:00.000',
        ];
    }

    public function testRefundsAPart(): void
    {
        $this->refund(400);

        self::assertSame(['refundPartially'], $this->steps);
        self::assertSame(400, $this->row['amount_refunded']);
        self::assertSame('400', $this->created[0]['amount']);
        self::assertSame('pi_1', $this->created[0]['payment_intent']);
        self::assertSame('requested_by_customer', $this->created[0]['reason']);
        self::assertArrayNotHasKey('instructions_email', $this->created[0]);
    }

    public function testRefundsEverything(): void
    {
        $this->refund(1000);

        self::assertSame(['refund'], $this->steps);
    }

    public function testRefundsTheRest(): void
    {
        $this->refund(400);
        $this->refund(600, 400, Uuid::randomHex());

        self::assertSame(['refundPartially', 'refund'], $this->steps);
    }

    public function testRepeatingARequestDoesNotRefundTwice(): void
    {
        $this->refund(400);
        $this->refund(400);

        self::assertCount(1, $this->created);
        self::assertSame(['refundPartially'], $this->steps);
    }

    public function testFinishesARefundWhoseAnswerWasLost(): void
    {
        $this->lostAnswers = 3;
        $this->assertFails('AAIX_STRIPE__REFUND_UNKNOWN', 1000);
        self::assertSame([], $this->steps);

        $this->refund(1000);

        self::assertSame(['refund'], $this->steps);
        self::assertCount(1, $this->refunds);
        self::assertCount(1, array_unique($this->idempotencyKeys));
    }

    public function testFinishesARefundThatCouldNotBeReadBack(): void
    {
        $this->failingReads = 3;
        $this->assertFails('AAIX_STRIPE__REFUND_UNKNOWN', 1000);

        $this->refund(1000);

        self::assertSame(['refund'], $this->steps);
        self::assertCount(1, $this->created);
    }

    public function testStopsWhenSomebodyElseRefundedMeanwhile(): void
    {
        $this->refund(400);

        $this->assertFails('AAIX_STRIPE__REFUNDED_MEANWHILE', 400, 0, Uuid::randomHex());
        self::assertCount(1, $this->created);
    }

    public function testRefundsNoMoreThanWhatIsLeft(): void
    {
        $this->assertFails('AAIX_STRIPE__INVALID_REFUND_AMOUNT', 1001);
        $this->assertFails('AAIX_STRIPE__INVALID_REFUND_AMOUNT', 0);
        $this->assertFails('AAIX_STRIPE__INVALID_REFUND_AMOUNT', -100);
        $this->refund(1000);
        $this->assertFails('AAIX_STRIPE__NOT_REFUNDABLE', 1, 1000, Uuid::randomHex());

        self::assertCount(1, $this->created);
    }

    public function testPassesOnWhyStripeRefused(): void
    {
        $this->row['method_type'] = 'refused';

        $this->assertFails('AAIX_STRIPE__REFUND_NOT_CREATED', 400);
        self::assertSame([], $this->steps);
    }

    public function testLetsStripeAskForTheBankAccount(): void
    {
        $this->row['method_type'] = 'konbini';
        $this->refund(400);

        self::assertSame('customer@example.com', $this->created[0]['instructions_email']);
    }

    private function assertFails(string $code, int $amount, int $knownRefunded = 0, string $requestRef = self::REQUEST): void
    {
        try {
            $this->refund($amount, $knownRefunded, $requestRef);
        } catch (RefundException $e) {
            self::assertSame($code, $e->getErrorCode());

            return;
        }
        self::fail('The refund went through.');
    }

    private function refund(int $amount, int $knownRefunded = 0, string $requestRef = self::REQUEST): void
    {
        $connection = $this->connection();
        $cipher = new SecretCipher('secret');
        $payments = new PaymentRepository($connection);
        $locks = new LockFactory(new InMemoryStore());
        $synchronizer = new PaymentSynchronizer(
            $payments,
            new AccountRepository($connection),
            new StripeClientFactory($cipher, new Client(['handler' => $this->stripe(...)])),
            new TransactionStateUpdater($this->stateHandler(), $connection, new NullLogger()),
            $locks,
        );
        $service = new RefundService($synchronizer, new RefundReader($synchronizer), new OrderLocks($locks), $connection);

        $payment = $payments->find(Uuid::fromBytesToHex($this->row['id']));
        self::assertInstanceOf(Payment::class, $payment);
        $service->refund($payment, $amount, $knownRefunded, RefundReason::RequestedByCustomer, $requestRef, Context::createCLIContext());
    }

    private function connection(): Connection
    {
        $account = [
            'id' => $this->row['account_id'], 'name' => 'Shop', 'account_ref' => null, 'livemode' => 0, 'publishable_key' => 'pk_test_1',
            'secret_key' => (new SecretCipher('secret'))->encrypt('sk_test_1'), 'secret_key_hint' => '', 'webhook_ref' => null,
            'webhook_secret' => null, 'available_methods' => '[]', 'synced_at' => null,
        ];
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(fn (string $sql) => str_contains($sql, 'aaix_stripe_account') ? $account : $this->row);
        $connection->method('fetchAllAssociative')->willReturnCallback(fn () => [$this->row]);
        $connection->method('update')->willReturnCallback(function (string $table, array $changes): int {
            $this->row = [...$this->row, ...$changes];

            return 1;
        });
        $connection->method('fetchOne')->willReturnCallback(fn (string $sql) => match (true) {
            str_contains($sql, 'order_customer') => 'customer@example.com',
            str_contains($sql, 'totalPrice') => '10.00',
            str_contains($sql, 'state_machine_history'), str_contains($sql, 'order_transaction newer') => false,
            default => $this->state,
        });

        return $connection;
    }

    private function stateHandler(): OrderTransactionStateHandler
    {
        $handler = $this->createStub(OrderTransactionStateHandler::class);
        foreach (['refund' => 'refunded', 'refundPartially' => 'refunded_partially'] as $method => $state) {
            $handler->method($method)->willReturnCallback(function () use ($method, $state): void {
                $this->steps[] = $method;
                $this->state = $state;
            });
        }

        return $handler;
    }

    private function stripe(RequestInterface $request): PromiseInterface
    {
        if ($request->getMethod() === 'POST') {
            return $this->createAtStripe($request);
        }
        if (str_ends_with($request->getUri()->getPath(), '/refunds')) {
            return self::answer(['data' => $this->refunds, 'has_more' => false]);
        }
        if ($this->created !== [] && $this->failingReads > 0) {
            --$this->failingReads;

            return self::answer(['error' => ['message' => 'Down']], 500);
        }

        return self::answer([
            'id' => 'pi_1',
            'status' => 'succeeded',
            'amount' => 1000,
            'amount_received' => 1000,
            'latest_charge' => ['amount_refunded' => array_sum(array_column($this->refunds, 'amount'))],
        ]);
    }

    private function createAtStripe(RequestInterface $request): PromiseInterface
    {
        if ($this->row['method_type'] === 'refused') {
            return self::answer(['error' => ['message' => 'Insufficient funds']], 400);
        }
        parse_str((string) $request->getBody(), $params);
        $key = $request->getHeaderLine('Idempotency-Key');
        if (!\in_array($key, $this->idempotencyKeys, true)) {
            $this->refunds[] = [
                'id' => 're_' . \count($this->refunds),
                'status' => 'succeeded',
                'amount' => (int) $params['amount'],
                'currency' => 'eur',
                'created' => 1798400000,
                'metadata' => $params['metadata'],
            ];
        }
        $this->idempotencyKeys[] = $key;
        $this->created[] = $params;

        if ($this->lostAnswers > 0) {
            --$this->lostAnswers;

            return Create::rejectionFor(new ConnectException('Timed out', $request, null, ['errno' => \CURLE_OPERATION_TIMEDOUT]));
        }

        return self::answer(end($this->refunds));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function answer(array $body, int $status = 200): PromiseInterface
    {
        return Create::promiseFor(new Response($status, [], json_encode($body, \JSON_THROW_ON_ERROR)));
    }
}
