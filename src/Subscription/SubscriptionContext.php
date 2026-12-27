<?php declare(strict_types=1);

namespace Aaix\StripePayments\Subscription;

use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Recognises purchases of Shopware's Subscriptions, whose classes only exist in its commercial plans.
 */
final class SubscriptionContext
{
    private const OWN_CART = 'subscription';
    private const MIXED_CART = 'subscriptionManagedContexts';

    public static function isActiveIn(SalesChannelContext $context): bool
    {
        $plans = $context->getExtension(self::MIXED_CART);

        return $context->hasExtension(self::OWN_CART)
            || ($plans !== null && method_exists($plans, 'all') && $plans->all() !== []);
    }

    /**
     * @return list<string>
     */
    public static function subscriptionIds(PaymentTransactionStruct $transaction): array
    {
        $recurring = $transaction->getRecurring();

        return match (true) {
            $recurring === null => [],
            method_exists($recurring, 'getSubscriptions') => array_values($recurring->getSubscriptions()->getIds()),
            default => [$recurring->getSubscriptionId()],
        };
    }
}
