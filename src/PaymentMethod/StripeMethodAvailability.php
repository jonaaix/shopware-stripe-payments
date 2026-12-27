<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Subscription\SubscriptionContext;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

final readonly class StripeMethodAvailability
{
    public function __construct(
        private AccountRepository $accounts,
        private StripeMethodCatalog $catalog,
    ) {
    }

    public function isAvailable(PaymentMethodEntity $paymentMethod, SalesChannelContext $context): bool
    {
        return $this->isOfferedBy($this->accounts->forSalesChannel($context->getSalesChannelId()), $paymentMethod, $context);
    }

    /**
     * @param iterable<PaymentMethodEntity> $paymentMethods
     *
     * @return list<string> ids of the Stripe methods that cannot be used right now
     */
    public function unavailableIds(iterable $paymentMethods, SalesChannelContext $context): array
    {
        $account = null;
        $ids = [];
        foreach ($paymentMethods as $paymentMethod) {
            if (!$this->isStripeMethod($paymentMethod)) {
                continue;
            }
            $account ??= $this->accounts->forSalesChannel($context->getSalesChannelId());
            if (!$this->isOfferedBy($account, $paymentMethod, $context)) {
                $ids[] = $paymentMethod->getId();
            }
        }

        return $ids;
    }

    private function isStripeMethod(PaymentMethodEntity $paymentMethod): bool
    {
        return str_starts_with((string) $paymentMethod->getTechnicalName(), StripeMethod::TECHNICAL_NAME_PREFIX);
    }

    private function isOfferedBy(?Account $account, PaymentMethodEntity $paymentMethod, SalesChannelContext $context): bool
    {
        $method = $this->catalog->findByTechnicalName($paymentMethod->getTechnicalName());

        return $method !== null
            && $account !== null
            && $account->offers($method->type)
            && ($method->isReusable || !SubscriptionContext::isActiveIn($context))
            && $method->supports($context->getCurrency()->getIsoCode(), $this->billingCountry($context), $this->isCompany($context));
    }

    private function isCompany(SalesChannelContext $context): bool
    {
        return trim((string) $context->getCustomer()?->getActiveBillingAddress()?->getCompany()) !== '';
    }

    private function billingCountry(SalesChannelContext $context): ?string
    {
        $address = $context->getCustomer()?->getActiveBillingAddress();

        return $address?->getCountry()?->getIso() ?? $context->getShippingLocation()->getCountry()->getIso();
    }
}
