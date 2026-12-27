<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Payment\IntentSnapshot;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Aaix\StripePayments\PaymentMethod\StripeMethod;
use Aaix\StripePayments\Subscription\SavedMethod;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\OrderEntity;

final class PaymentIntentRequestBuilder
{
    private const BANK_TRANSFER_COUNTRIES = ['BE', 'DE', 'ES', 'FR', 'IE', 'NL'];
    private const DEFAULT_BANK_TRANSFER_COUNTRY = 'DE';

    /**
     * @return array<string, mixed>
     */
    public function build(
        Payment $payment,
        StripeMethod $method,
        OrderEntity $order,
        string $returnUrl,
        ?string $confirmationToken,
        ?string $customerRef,
        ?MandateAcceptance $acceptance = null,
    ): array {
        return [...$this->common($payment, $order), ...array_filter([
            // Confirmation tokens default to approvals in Stripe.js, which is gone once the order is placed.
            'use_stripe_sdk' => false,
            'return_url' => $returnUrl,
            'allowed_payment_method_types' => $method->intentTypes(),
            'confirmation_token' => $confirmationToken,
            'payment_method_data' => $confirmationToken === null ? $this->methodData($method, $order) : null,
            'payment_method_options' => $this->methodOptions($method, $order->getBillingAddress()),
            'customer' => $customerRef,
            'setup_future_usage' => $acceptance === null ? null : 'off_session',
            // A confirmation token already carries the consent the customer gave in the payment fields.
            'mandate_data' => $confirmationToken === null ? $acceptance?->toStripe() : null,
        ], static fn (mixed $value) => $value !== null)];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildRenewal(Payment $payment, SavedMethod $method, OrderEntity $order): array
    {
        return [
            ...$this->common($payment, $order),
            'off_session' => true,
            'allowed_payment_method_types' => [$method->type],
            'customer' => $method->customerRef,
            'payment_method' => $method->methodRef,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function customer(OrderEntity $order): array
    {
        $billing = $this->billingDetails($order);

        return array_filter(['name' => $billing['name'] ?? null, 'email' => $billing['email'] ?? null, 'address' => $billing['address'] ?? null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function common(Payment $payment, OrderEntity $order): array
    {
        return array_filter([
            'amount' => $payment->amount,
            'currency' => strtolower($payment->currency),
            'confirm' => true,
            'description' => (string) $order->getOrderNumber(),
            'shipping' => $this->shipping($order),
            'metadata' => [
                PaymentSynchronizer::METADATA_KEY => $payment->id,
                'order_number' => (string) $order->getOrderNumber(),
            ],
            'expand' => IntentSnapshot::EXPAND,
        ], static fn (mixed $value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function methodData(StripeMethod $method, OrderEntity $order): array
    {
        return ['type' => $method->type, 'billing_details' => $this->billingDetails($order)];
    }

    /**
     * @return array<string, mixed>
     */
    private function billingDetails(OrderEntity $order): array
    {
        $address = $order->getBillingAddress();

        return array_filter([
            'email' => $order->getOrderCustomer()?->getEmail(),
            'name' => $address === null ? null : self::fullName($address),
            'phone' => $address?->getPhoneNumber() ?: null,
            'address' => $address === null ? null : self::address($address),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function shipping(OrderEntity $order): ?array
    {
        $address = $order->getDeliveries()?->first()?->getShippingOrderAddress();

        return $address === null ? null : array_filter([
            'name' => self::fullName($address),
            'phone' => $address->getPhoneNumber() ?: null,
            'address' => self::address($address),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function methodOptions(StripeMethod $method, ?OrderAddressEntity $billing): ?array
    {
        $country = $billing?->getCountry()?->getIso();

        return match ($method->type) {
            'wechat_pay' => ['wechat_pay' => ['client' => 'web']],
            'customer_balance' => ['customer_balance' => [
                'funding_type' => 'bank_transfer',
                'bank_transfer' => [
                    'type' => 'eu_bank_transfer',
                    'eu_bank_transfer' => [
                        'country' => \in_array($country, self::BANK_TRANSFER_COUNTRIES, true) ? $country : self::DEFAULT_BANK_TRANSFER_COUNTRY,
                    ],
                ],
            ]],
            default => null,
        };
    }

    private static function fullName(OrderAddressEntity $address): string
    {
        return trim($address->getFirstName() . ' ' . $address->getLastName());
    }

    /**
     * @return array<string, string>
     */
    private static function address(OrderAddressEntity $address): array
    {
        return array_filter([
            'line1' => $address->getStreet(),
            'line2' => $address->getAdditionalAddressLine1(),
            'postal_code' => $address->getZipcode(),
            'city' => $address->getCity(),
            'state' => $address->getCountryState()?->getShortCode(),
            'country' => $address->getCountry()?->getIso(),
        ]);
    }
}
