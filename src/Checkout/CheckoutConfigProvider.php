<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;
use Aaix\StripePayments\Subscription\SubscriptionContext;
use Aaix\StripePayments\Subscription\SubscriptionOrderDetector;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Payment\PaymentMethodCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Everything the storefront script needs to collect payment details, for any checkout that wants to use it.
 *
 * @phpstan-type Billing array{name: string, email: string, phone: string|null, address: array<string, string|null>}
 */
final readonly class CheckoutConfigProvider
{
    private const SCRIPT = 'bundles/aaixstripepayments/storefront/aaix-stripe-payments.js';

    public function __construct(
        private AccountRepository $accounts,
        private StripeMethodCatalog $catalog,
        #[Autowire(service: 'assets.packages')]
        private Packages $assets,
        private TranslatorInterface $translator,
        private SubscriptionOrderDetector $subscriptionOrders,
    ) {
    }

    /**
     * @return array{
     *     scriptUrl: string,
     *     publishableKey: string,
     *     locale: string,
     *     amount: int,
     *     currency: string,
     *     fieldName: string,
     *     savesMethod: bool,
     *     unavailableMessage: string,
     *     methods: array<string, array{types: list<string>, collectsDetails: bool, wallet: string|null}>,
     *     billing: Billing|null
     * }|null
     */
    public function forCheckout(PaymentMethodCollection $paymentMethods, float $amount, SalesChannelContext $context): ?array
    {
        $customer = $context->getCustomer();

        return $this->provide(
            $paymentMethods,
            $amount,
            $context->getCurrency()->getIsoCode(),
            self::billing($customer?->getActiveBillingAddress(), $customer?->getEmail()),
            SubscriptionContext::isActiveIn($context),
            $context,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forOrder(PaymentMethodCollection $paymentMethods, OrderEntity $order, SalesChannelContext $context): ?array
    {
        return $this->provide(
            $paymentMethods,
            $order->getAmountTotal(),
            $order->getCurrency()?->getIsoCode() ?? $context->getCurrency()->getIsoCode(),
            self::billing($order->getBillingAddress(), $order->getOrderCustomer()?->getEmail()),
            $this->subscriptionOrders->isSubscriptionOrder($order, $context),
            $context,
        );
    }

    /**
     * @param Billing|null $billing
     *
     * @return array<string, mixed>|null
     */
    private function provide(
        PaymentMethodCollection $paymentMethods,
        float $amount,
        string $currency,
        ?array $billing,
        bool $savesMethod,
        SalesChannelContext $context,
    ): ?array {
        $methods = [];
        foreach ($paymentMethods as $paymentMethod) {
            $method = $this->catalog->findByTechnicalName($paymentMethod->getTechnicalName());
            if ($method !== null) {
                $methods[$paymentMethod->getId()] = [
                    'types' => $method->intentTypes(),
                    'collectsDetails' => $method->collectsDetails && $amount > 0,
                    'wallet' => $amount > 0 ? $method->wallet : null,
                ];
            }
        }
        $account = $methods === [] ? null : $this->accounts->forSalesChannel($context->getSalesChannelId());
        if ($account === null) {
            return null;
        }

        return [
            'scriptUrl' => $this->assets->getUrl(self::SCRIPT, 'asset'),
            'publishableKey' => $account->publishableKey,
            'locale' => $context->getLanguageInfo()->localeCode,
            'amount' => MinorUnits::fromAmount($amount, $currency),
            'currency' => strtolower($currency),
            'fieldName' => StripePaymentHandler::CONFIRMATION_TOKEN_FIELD,
            'savesMethod' => $savesMethod,
            'unavailableMessage' => strip_tags($this->translator->trans('aaixStripe.checkout.unavailable')),
            'methods' => $methods,
            'billing' => $billing,
        ];
    }

    /**
     * @return Billing|null
     */
    private static function billing(CustomerAddressEntity|OrderAddressEntity|null $address, ?string $email): ?array
    {
        return $address === null || $email === null ? null : [
            'name' => trim($address->getFirstName() . ' ' . $address->getLastName()),
            'email' => $email,
            'phone' => $address->getPhoneNumber() ?: null,
            'address' => [
                'line1' => $address->getStreet(),
                'line2' => $address->getAdditionalAddressLine1(),
                'postalCode' => $address->getZipcode(),
                'city' => $address->getCity(),
                'state' => $address->getCountryState()?->getShortCode(),
                'country' => $address->getCountry()?->getIso(),
            ],
        ];
    }
}
