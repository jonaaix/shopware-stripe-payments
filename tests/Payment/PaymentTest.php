<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Payment\IntentSnapshot;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentClaim;
use Aaix\StripePayments\Payment\PaymentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentTest extends TestCase
{
    #[DataProvider('claims')]
    public function testSaysWhatItMeansForAnotherAttempt(PaymentClaim $expected, PaymentStatus $status, int $received = 0, int $refunded = 0, ?string $dispute = null, int $amountDue = 1000): void
    {
        $payment = new Payment(
            'p', 'a', 'o', 't', 'pi_1', 'card', null, $status, 'EUR', 1000,
            $received, $refunded, null, null, null, null, $dispute, null, null, new \DateTimeImmutable(),
        );

        self::assertSame($expected, $payment->claimOn($amountDue));
    }

    /**
     * @return iterable<string, array{0: PaymentClaim, 1: PaymentStatus, 2?: int, 3?: int, 4?: string|null, 5?: int}>
     */
    public static function claims(): iterable
    {
        yield 'paid' => [PaymentClaim::Covers, PaymentStatus::Succeeded, 1000];
        yield 'direct debit on its way' => [PaymentClaim::Covers, PaymentStatus::Processing];
        yield 'paid, order got cheaper' => [PaymentClaim::Covers, PaymentStatus::Succeeded, 1000, 0, null, 800];
        yield 'paid, order got more expensive' => [PaymentClaim::NeedsReview, PaymentStatus::Succeeded, 1000, 0, null, 1500];
        yield 'direct debit too low' => [PaymentClaim::NeedsReview, PaymentStatus::Processing, 0, 0, null, 1500];
        yield 'partly refunded' => [PaymentClaim::NeedsReview, PaymentStatus::Succeeded, 1000, 400];
        yield 'fully refunded' => [PaymentClaim::None, PaymentStatus::Succeeded, 1000, 1000];
        yield 'dispute open' => [PaymentClaim::NeedsReview, PaymentStatus::Succeeded, 1000, 0, 'needs_response'];
        yield 'dispute lost' => [PaymentClaim::None, PaymentStatus::Succeeded, 1000, 0, 'lost'];
        yield 'dispute won' => [PaymentClaim::Covers, PaymentStatus::Succeeded, 1000, 0, 'won'];
        yield 'part of a bank transfer' => [PaymentClaim::NeedsReview, PaymentStatus::RequiresAction, 400];
        yield 'left at the bank' => [PaymentClaim::None, PaymentStatus::RequiresAction];
        yield 'answer lost' => [PaymentClaim::BeingChecked, PaymentStatus::Created];
        yield 'declined' => [PaymentClaim::None, PaymentStatus::RequiresPaymentMethod];
        yield 'cancelled' => [PaymentClaim::None, PaymentStatus::Canceled];
    }

    public function testReadsAPartlyPaidBankTransfer(): void
    {
        $snapshot = IntentSnapshot::fromStripe([
            'id' => 'pi_1',
            'status' => 'requires_action',
            'amount' => 1000,
            'amount_received' => 0,
            'next_action' => [
                'type' => 'display_bank_transfer_instructions',
                'display_bank_transfer_instructions' => ['amount_remaining' => 600, 'hosted_instructions_url' => 'https://x'],
            ],
        ]);

        self::assertSame(400, $snapshot->amountReceived);
    }
}
