<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Checkout;

use Aaix\StripePayments\Checkout\MandateAcceptance;
use Aaix\StripePayments\Checkout\PaymentIntentRequestBuilder;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;
use Aaix\StripePayments\Subscription\SavedMethod;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\OrderEntity;

final class PaymentIntentRequestBuilderTest extends TestCase
{
    public function testAsksForARedirectWhenTheBankWantsAnApproval(): void
    {
        $request = $this->build('card', 'ctoken_1');

        self::assertFalse($request['use_stripe_sdk']);
        self::assertSame('https://shop.example/return', $request['return_url']);
        self::assertSame(['card'], $request['allowed_payment_method_types']);
        self::assertSame('ctoken_1', $request['confirmation_token']);
        self::assertArrayNotHasKey('payment_method_data', $request);
    }

    public function testAllowsTheTypesTheWalletButtonIsBuiltWith(): void
    {
        self::assertSame(['card'], $this->build('apple_pay', 'ctoken_1')['allowed_payment_method_types']);
        self::assertSame(['card'], $this->build('google_pay', 'ctoken_1')['allowed_payment_method_types']);
        self::assertSame(['card', 'link'], $this->build('link', 'ctoken_1')['allowed_payment_method_types']);
    }

    public function testSendsTheMethodItselfWhenNothingWasEntered(): void
    {
        $request = $this->build('klarna', null);

        self::assertSame('klarna', $request['payment_method_data']['type']);
        self::assertArrayNotHasKey('confirmation_token', $request);
    }

    public function testAsksToSaveTheMethodOnlyForASubscription(): void
    {
        $acceptance = new MandateAcceptance('203.0.113.7', 'Browser');

        self::assertArrayNotHasKey('setup_future_usage', $this->build('card', 'ctoken_1'));
        self::assertArrayNotHasKey('mandate_data', $this->build('paypal', null));
        self::assertSame('off_session', $this->build('card', 'ctoken_1', $acceptance)['setup_future_usage']);
        self::assertArrayNotHasKey('mandate_data', $this->build('card', 'ctoken_1', $acceptance));
        self::assertSame('203.0.113.7', $this->build('paypal', null, $acceptance)['mandate_data']['customer_acceptance']['online']['ip_address']);
    }

    public function testChargesTheSavedMethodWithoutTheCustomer(): void
    {
        $request = (new PaymentIntentRequestBuilder())->buildRenewal(self::payment('ideal'), new SavedMethod('a', 'cus_1', 'pm_1', 'sepa_debit'), new OrderEntity());

        self::assertTrue($request['off_session']);
        self::assertTrue($request['confirm']);
        self::assertSame(1000, $request['amount']);
        self::assertSame('cus_1', $request['customer']);
        self::assertSame('pm_1', $request['payment_method']);
        self::assertSame(['sepa_debit'], $request['allowed_payment_method_types']);
        self::assertArrayNotHasKey('return_url', $request);
    }

    private static function payment(string $type): Payment
    {
        return new Payment(
            'p', 'a', 'o', 't', null, $type, null, PaymentStatus::Created, 'EUR', 1000,
            0, 0, null, null, null, null, null, null, null, new \DateTimeImmutable(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function build(string $type, ?string $confirmationToken, ?MandateAcceptance $acceptance = null): array
    {
        $method = (new StripeMethodCatalog())->find($type) ?? throw new \LogicException('Unknown method.');

        return (new PaymentIntentRequestBuilder())->build(self::payment($type), $method, new OrderEntity(), 'https://shop.example/return', $confirmationToken, null, $acceptance);
    }
}
