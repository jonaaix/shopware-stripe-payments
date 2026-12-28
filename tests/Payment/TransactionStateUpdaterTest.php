<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Payment\NextStep;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Framework\Context;

final class TransactionStateUpdaterTest extends TestCase
{
    private const ORDER = '01a0b45ef3e373739f6c818372f6a4f8';
    private const TRANSACTION = '01a0b45ef3e373739f6c818372843d4c';

    /**
     * @var list<string>
     */
    private array $steps = [];

    /**
     * @param list<string> $expected
     */
    #[DataProvider('changes')]
    public function testFollowsStripe(string $current, Payment $before, Payment $after, array $expected, bool $wasSetByHand = false, bool $hasDownloads = false, bool $hasUnsuccessfulAttempt = false, string $amountDue = '10.00', bool $wasReplaced = false, bool $isNoLongerExpected = false): void
    {
        $context = Context::createCLIContext();
        $this->updater($current, $wasSetByHand, $hasDownloads, $hasUnsuccessfulAttempt, $amountDue, $wasReplaced, $isNoLongerExpected)->follow($before, $after, $context);

        self::assertSame($expected, $this->steps);
        self::assertFalse($context->hasState(Context::SKIP_TRIGGER_FLOW));
        self::assertFalse($context->hasExtension(SendMailAction::MAIL_CONFIG_EXTENSION));
    }

    /**
     * @return iterable<string, array{0: string, 1: Payment, 2: Payment, 3: list<string>, 4?: bool, 5?: bool, 6?: bool, 7?: string, 8?: bool, 9?: bool}>
     */
    public static function changes(): iterable
    {
        yield 'part of the order returned' => ['paid', self::payment(0), self::payment(400), ['refundPartially']];
        yield 'another part returned' => ['refunded_partially', self::payment(400), self::payment(700), []];
        yield 'rest returned' => ['refunded_partially', self::payment(700), self::payment(1000), ['refund']];
        yield 'everything returned at once' => ['paid', self::payment(0), self::payment(1000), ['refund']];
        yield 'partial refund failed' => ['refunded_partially', self::payment(400), self::payment(0), ['reopen (quiet)', 'paid (quiet)']];
        yield 'inquiry opened' => ['paid', self::payment(0), self::payment(0, 'warning_needs_response'), []];
        yield 'inquiry became a dispute' => ['paid', self::payment(0, 'warning_needs_response'), self::payment(0, 'needs_response'), ['chargeback']];
        yield 'part refunded during an inquiry' => [
            'paid', self::payment(0, 'warning_needs_response'), self::payment(400, 'warning_needs_response'), ['refundPartially'],
        ];
        yield 'inquiry settled by a refund' => ['paid', self::payment(0, 'warning_needs_response'), self::payment(1000, 'warning_closed'), ['refund']];
        yield 'inquiry closed without a refund' => ['paid', self::payment(0, 'warning_under_review'), self::payment(0, 'warning_closed'), []];
        yield 'inquiry an earlier version took for a dispute' => [
            'chargeback', self::payment(0, 'warning_needs_response'), self::payment(0, 'warning_needs_response'), ['paid (quiet)'],
        ];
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
        yield 'cancelled by hand, no news from Stripe' => ['cancelled', self::payment(0), self::payment(0), [], true];
        yield 'refund stored, state change interrupted' => ['paid', self::payment(400), self::payment(400), ['refundPartially']];
        yield 'attempt expired after the order was paid otherwise' => [
            'paid', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0, null, PaymentStatus::Canceled), [],
        ];
        yield 'attempt expired, order still unpaid' => [
            'unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0, null, PaymentStatus::Canceled), ['cancel'],
        ];
        yield 'payment stored, state change interrupted' => ['open', self::payment(0), self::payment(0), ['paid (no mail)']];
        yield 'waiting for the bank' => [
            'open', self::payment(0, null, PaymentStatus::Created), self::payment(0, null, PaymentStatus::RequiresAction), ['processUnconfirmed (no mail)'],
        ];
        yield 'approved at the bank' => ['unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0), ['paid (no mail)']];
        yield 'downloads approved at the bank' => [
            'unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0), ['paid'], false, true,
        ];
        yield 'second attempt paid after a failed one' => [
            'open', self::payment(0, null, PaymentStatus::Created), self::payment(0), ['paid'], false, false, true,
        ];
        yield 'direct debit collected days later' => ['in_progress', self::payment(0, null, PaymentStatus::Processing), self::payment(0), ['paid']];
        yield 'bank transfer arrived' => [
            'unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction, new NextStep(NextStep::INSTRUCTIONS, 'https://x')), self::payment(0), ['paid'],
        ];
        yield 'full refund failed' => ['refunded', self::payment(1000), self::payment(0), ['reopen (quiet)', 'paid (quiet)']];
        yield 'one of two refunds failed' => [
            'refunded', self::payment(1000), self::payment(400), ['reopen (quiet)', 'paid (quiet)', 'refundPartially (quiet)'],
        ];
        yield 'paid, but the customer came back too early' => ['cancelled', self::payment(0), self::payment(0), ['paid'], false, false, true];
        yield 'customer switched to another method' => ['cancelled', self::payment(0), self::payment(0), [], false, false, true, '10.00', true];
        yield 'rest returned, state change interrupted' => ['refunded_partially', self::payment(1000), self::payment(1000), ['refund']];
        yield 'dispute won, state change interrupted' => ['chargeback', self::payment(0, 'won'), self::payment(0, 'won'), ['paid (quiet)']];
        yield 'order got more expensive before the payment' => [
            'unconfirmed', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0), ['payPartially'], false, false, false, '15.00',
        ];
        yield 'order got more expensive and was cancelled' => [
            'cancelled', self::payment(0, null, PaymentStatus::Canceled), self::payment(0), ['reopen (quiet)', 'payPartially'], false, false, false, '15.00',
        ];
        yield 'order got more expensive after the payment' => ['paid', self::payment(0), self::payment(0), [], false, false, false, '15.00'];
        yield 'part of a bank transfer arrived' => [
            'unconfirmed',
            self::payment(0, null, PaymentStatus::RequiresAction, null, 0),
            self::payment(0, null, PaymentStatus::RequiresAction, null, 400),
            ['payPartially'],
        ];
        yield 'bank transfer arrived after the order was cancelled' => [
            'cancelled', self::payment(0, null, PaymentStatus::RequiresAction, new NextStep(NextStep::INSTRUCTIONS, 'https://x')), self::payment(0),
            ['paid (no mail)'], false, false, true, '10.00', false, true,
        ];
        yield 'part of a bank transfer arrived after the order was cancelled' => [
            'cancelled',
            self::payment(0, null, PaymentStatus::RequiresAction, null, 0),
            self::payment(0, null, PaymentStatus::RequiresAction, null, 400),
            ['reopen (quiet)', 'payPartially (no mail)'], false, false, true, '10.00', false, true,
        ];
        yield 'order cancelled, still no money' => [
            'cancelled', self::payment(0, null, PaymentStatus::RequiresAction), self::payment(0, null, PaymentStatus::RequiresAction), [], false, false, true, '10.00', false, true,
        ];
        yield 'refund reopened by hand' => ['open', self::payment(1000), self::payment(1000), [], true];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('statesWhenLeaving')]
    public function testClosesAnUnpaidTransaction(string $current, array $expected): void
    {
        $this->updater($current)->leave(self::TRANSACTION, Context::createCLIContext());

        self::assertSame($expected, $this->steps);
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>}>
     */
    public static function statesWhenLeaving(): iterable
    {
        yield 'waiting for money' => ['unconfirmed', ['cancel']];
        yield 'already closed' => ['cancelled', []];
        yield 'money arrived meanwhile' => ['paid', []];
    }

    private function updater(string $current, bool $wasSetByHand = false, bool $hasDownloads = false, bool $hasUnsuccessfulAttempt = false, string $amountDue = '10.00', bool $wasReplaced = false, bool $isNoLongerExpected = false): TransactionStateUpdater
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(static fn (string $sql) => match (true) {
            str_contains($sql, 'history.to_state_id') => $hasUnsuccessfulAttempt,
            str_contains($sql, 'state_machine_history') => $wasSetByHand,
            str_contains($sql, 'order_line_item_download') => $hasDownloads,
            str_contains($sql, 'order_transaction other') => $isNoLongerExpected,
            str_contains($sql, 'order_transaction newer') => $wasReplaced,
            str_contains($sql, 'totalPrice') => $amountDue,
            default => $current,
        });

        $handler = $this->createStub(OrderTransactionStateHandler::class);
        foreach (['reopen', 'paid', 'payPartially', 'refund', 'refundPartially', 'chargeback', 'cancel', 'processUnconfirmed'] as $method) {
            $handler->method($method)->willReturnCallback(function (string $id, Context $context) use ($method): void {
                $this->steps[] = $method . match (true) {
                    $context->hasState(Context::SKIP_TRIGGER_FLOW) => ' (quiet)',
                    $context->hasExtension(SendMailAction::MAIL_CONFIG_EXTENSION) => ' (no mail)',
                    default => '',
                };
            });
        }

        return new TransactionStateUpdater($handler, $connection, new NullLogger());
    }

    private static function payment(int $refunded, ?string $dispute = null, PaymentStatus $status = PaymentStatus::Succeeded, ?NextStep $nextStep = null, ?int $received = null): Payment
    {
        return new Payment(
            'p', 'a', self::ORDER, self::TRANSACTION, 'pi_1', 'card', null, $status, 'EUR', 1000,
            $received ?? ($status === PaymentStatus::Succeeded ? 1000 : 0), $refunded, null, null, null, null, $dispute, null, $nextStep, new \DateTimeImmutable(),
        );
    }
}
