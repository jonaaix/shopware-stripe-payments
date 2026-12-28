<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Payment\PaymentRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Uuid\Uuid;

final class PaymentRepositoryTest extends TestCase
{
    /**
     * @param array<string, string> $attempts status by intent, newest first
     */
    #[DataProvider('attempts')]
    public function testFindsTheAttemptThatCounts(?string $expected, array $attempts): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn(array_map(self::row(...), array_keys($attempts), $attempts));

        self::assertSame($expected, (new PaymentRepository($connection))->leadingForTransaction(Uuid::randomHex())?->intentRef);
    }

    /**
     * @return iterable<string, array{string|null, array<string, string>}>
     */
    public static function attempts(): iterable
    {
        yield 'paid at the second attempt' => ['pi_2', ['pi_2' => 'succeeded', 'pi_1' => 'canceled']];
        yield 'second attempt waits for the bank' => ['pi_2', ['pi_2' => 'requires_action', 'pi_1' => 'canceled']];
        yield 'first attempt paid late, second declined' => ['pi_1', ['pi_2' => 'requires_payment_method', 'pi_1' => 'succeeded']];
        yield 'paid twice, the newer one refunded' => ['pi_1', ['pi_2' => 'refunded', 'pi_1' => 'succeeded']];
        yield 'paid again after a lost dispute' => ['pi_2', ['pi_2' => 'succeeded', 'pi_1' => 'lost']];
        yield 'only a refunded payment' => ['pi_1', ['pi_2' => 'canceled', 'pi_1' => 'refunded']];
        yield 'no attempt' => [null, []];
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $intentRef, string $status): array
    {
        return [
            'id' => Uuid::randomBytes(),
            'account_id' => Uuid::randomBytes(),
            'order_id' => Uuid::randomBytes(),
            'order_transaction_id' => Uuid::randomBytes(),
            'payment_intent_ref' => $intentRef,
            'method_type' => 'card',
            'method_label' => null,
            'status' => \in_array($status, ['refunded', 'lost'], true) ? 'succeeded' : $status,
            'currency' => 'EUR',
            'amount' => 1000,
            'amount_received' => 1000,
            'amount_refunded' => $status === 'refunded' ? 1000 : 0,
            'fee' => null,
            'net' => null,
            'settlement_currency' => null,
            'risk_level' => null,
            'dispute_status' => $status === 'lost' ? 'lost' : null,
            'failure_reason' => null,
            'next_step' => null,
            'card_brand' => null,
            'card_funding' => null,
            'source_country' => null,
            'wallet' => null,
            'is_authenticated' => 0,
            'customer_ref' => null,
            'amount_surplus' => 0,
            'created_at' => '2026-12-27 10:00:00.000',
        ];
    }
}
