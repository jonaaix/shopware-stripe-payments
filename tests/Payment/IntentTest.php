<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Payment\IntentSnapshot;
use Aaix\StripePayments\Payment\NextStep;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\Payment\TransactionStateMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IntentTest extends TestCase
{
    public function testReadsASettledCardPayment(): void
    {
        $snapshot = IntentSnapshot::fromStripe([
            'id' => 'pi_1',
            'status' => 'succeeded',
            'amount_received' => 1000,
            'latest_charge' => [
                'amount_refunded' => 250,
                'disputed' => false,
                'outcome' => ['risk_level' => 'normal'],
                'payment_method_details' => ['type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'wallet' => null]],
                'balance_transaction' => ['fee' => 40, 'net' => 960, 'currency' => 'eur'],
            ],
        ]);

        self::assertSame('Visa •••• 4242', $snapshot->methodLabel);
        self::assertSame([40, 960, 'EUR', 250], [$snapshot->fee, $snapshot->net, $snapshot->settlementCurrency, $snapshot->amountRefunded]);
    }

    public function testPrefersTheDeclineCodeAsFailureReason(): void
    {
        $snapshot = IntentSnapshot::fromStripe([
            'id' => 'pi_1',
            'status' => 'requires_payment_method',
            'latest_charge' => null,
            'last_payment_error' => ['code' => 'card_declined', 'decline_code' => 'insufficient_funds'],
        ]);

        self::assertSame('insufficient_funds', $snapshot->failureReason);
    }

    /**
     * @param array<string, mixed>|null $nextAction
     */
    #[DataProvider('nextActions')]
    public function testReadsTheNextStep(?array $nextAction, ?NextStep $expected): void
    {
        self::assertEquals($expected, NextStep::fromStripe($nextAction));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, NextStep|null}>
     */
    public static function nextActions(): iterable
    {
        yield 'none' => [null, null];
        yield 'redirect' => [
            ['type' => 'redirect_to_url', 'redirect_to_url' => ['url' => 'https://hooks.stripe.com/3ds']],
            new NextStep(NextStep::REDIRECT, 'https://hooks.stripe.com/3ds'),
        ];
        yield 'bank transfer' => [
            ['type' => 'display_bank_transfer_instructions', 'display_bank_transfer_instructions' => ['hosted_instructions_url' => 'https://payments.stripe.com/x']],
            new NextStep(NextStep::INSTRUCTIONS, 'https://payments.stripe.com/x'),
        ];
        yield 'app approval' => [['type' => 'blik_authorize', 'blik_authorize' => []], new NextStep(NextStep::APPROVE)];
    }

    #[DataProvider('states')]
    public function testMapsToTheOrderState(?string $expected, PaymentStatus $status, int $refunded = 0, ?string $dispute = null, ?string $failure = null): void
    {
        self::assertSame($expected, TransactionStateMapper::targetState(self::payment($status, $refunded, $dispute, $failure)));
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function states(): iterable
    {
        yield 'paid' => ['paid', PaymentStatus::Succeeded];
        yield 'partly refunded' => ['refunded_partially', PaymentStatus::Succeeded, 400];
        yield 'refunded' => ['refunded', PaymentStatus::Succeeded, 1000];
        yield 'open dispute' => ['chargeback', PaymentStatus::Succeeded, 0, 'needs_response'];
        yield 'won dispute' => ['paid', PaymentStatus::Succeeded, 0, 'won'];
        yield 'processing' => ['in_progress', PaymentStatus::Processing];
        yield 'waiting for the customer' => ['unconfirmed', PaymentStatus::RequiresAction];
        yield 'declined' => ['failed', PaymentStatus::RequiresPaymentMethod, 0, null, 'card_declined'];
        yield 'not tried yet' => [null, PaymentStatus::RequiresPaymentMethod];
        yield 'never reached Stripe' => [null, PaymentStatus::Abandoned];
    }

    private static function payment(PaymentStatus $status, int $refunded, ?string $dispute, ?string $failure): Payment
    {
        return new Payment(
            'p', 'a', 'o', 't', 'pi_1', 'card', null, $status, 'EUR', 1000,
            $status === PaymentStatus::Succeeded ? 1000 : 0, $refunded, null, null, null, null, $dispute, $failure, null, new \DateTimeImmutable(),
        );
    }
}
