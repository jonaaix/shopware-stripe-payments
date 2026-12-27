<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;

final class TransactionStateUpdaterTest extends TestCase
{
    private const TRANSACTION = '01a0b45ef3e373739f6c818372843d4c';

    /**
     * @var list<string>
     */
    private array $steps = [];

    /**
     * @param list<string> $expected
     */
    #[DataProvider('changes')]
    public function testFollowsStripe(string $current, Payment $before, Payment $after, array $expected): void
    {
        $context = Context::createCLIContext();
        $this->updater($current)->follow($before, $after, $context);

        self::assertSame($expected, $this->steps);
        self::assertFalse($context->hasState(Context::SKIP_TRIGGER_FLOW));
    }

    /**
     * @return iterable<string, array{string, Payment, Payment, list<string>}>
     */
    public static function changes(): iterable
    {
        yield 'part of the order returned' => ['paid', self::payment(0), self::payment(400), ['refundPartially']];
        yield 'another part returned' => ['refunded_partially', self::payment(400), self::payment(700), []];
        yield 'rest returned' => ['refunded_partially', self::payment(700), self::payment(1000), ['refund']];
        yield 'everything returned at once' => ['paid', self::payment(0), self::payment(1000), ['refund']];
        yield 'partial refund failed' => ['refunded_partially', self::payment(400), self::payment(0), ['reopen (quiet)', 'paid (quiet)']];
        yield 'dispute after a partial refund' => [
            'refunded_partially', self::payment(400), self::payment(400, 'needs_response'), ['reopen (quiet)', 'paid (quiet)', 'chargeback'],
        ];
        yield 'dispute won after a partial refund' => [
            'chargeback', self::payment(400, 'needs_response'), self::payment(400, 'won'), ['paid (quiet)', 'refundPartially (quiet)'],
        ];
        yield 'disputed before the payment was noticed' => [
            'open', self::payment(0, null, PaymentStatus::Created), self::payment(0, 'needs_response'), ['paid (quiet)', 'chargeback'],
        ];
        yield 'partly refunded before the payment was noticed' => [
            'unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(400), ['paid (quiet)', 'refundPartially'],
        ];
        yield 'state set by hand, no news from Stripe' => ['refunded_partially', self::payment(0), self::payment(0), []];
        yield 'cancelled by hand, no news from Stripe' => ['cancelled', self::payment(0), self::payment(0), []];
        yield 'refund stored, state change interrupted' => ['paid', self::payment(400), self::payment(400), ['refundPartially']];
        yield 'attempt expired after the order was paid otherwise' => [
            'paid', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0, null, PaymentStatus::Canceled), [],
        ];
        yield 'attempt expired, order still unpaid' => [
            'unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0, null, PaymentStatus::Canceled), ['cancel'],
        ];
        yield 'payment stored, state change interrupted' => ['open', self::payment(0), self::payment(0), ['paid']];
    }

    private function updater(string $current): TransactionStateUpdater
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($current);

        $handler = $this->createStub(OrderTransactionStateHandler::class);
        foreach (['reopen', 'paid', 'refund', 'refundPartially', 'chargeback', 'cancel'] as $method) {
            $handler->method($method)->willReturnCallback(function (string $id, Context $context) use ($method): void {
                $this->steps[] = $method . ($context->hasState(Context::SKIP_TRIGGER_FLOW) ? ' (quiet)' : '');
            });
        }

        return new TransactionStateUpdater($handler, $connection, new NullLogger());
    }

    private static function payment(int $refunded, ?string $dispute = null, PaymentStatus $status = PaymentStatus::Succeeded): Payment
    {
        return new Payment(
            'p', 'a', 'o', self::TRANSACTION, 'pi_1', 'card', null, $status, 'EUR', 1000,
            1000, $refunded, null, null, null, null, $dispute, null, null, new \DateTimeImmutable(),
        );
    }
}
