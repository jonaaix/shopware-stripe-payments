<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Checkout;

use Aaix\StripePayments\Checkout\PaymentIntentRequestBuilder;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;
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

    /**
     * @return array<string, mixed>
     */
    private function build(string $type, ?string $confirmationToken): array
    {
        $payment = new Payment(
            'p', 'a', 'o', 't', null, $type, null, PaymentStatus::Created, 'EUR', 1000,
            0, 0, null, null, null, null, null, null, null, new \DateTimeImmutable(),
        );
        $method = (new StripeMethodCatalog())->find($type) ?? throw new \LogicException('Unknown method.');

        return (new PaymentIntentRequestBuilder())->build($payment, $method, new OrderEntity(), 'https://shop.example/return', $confirmationToken, null);
    }
}
