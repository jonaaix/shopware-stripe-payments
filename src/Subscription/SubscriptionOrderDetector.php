<?php declare(strict_types=1);

namespace Aaix\StripePayments\Subscription;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

final readonly class SubscriptionOrderDetector
{
    public function __construct(private SubscriptionPaymentRepository $subscriptionPayments)
    {
    }

    public function isSubscriptionOrder(OrderEntity $order, SalesChannelContext $context): bool
    {
        return SubscriptionContext::isActiveIn($context)
            || $order->getExtensionOfType('foreignKeys', ArrayStruct::class)?->get('subscriptionId') !== null
            || $this->subscriptionPayments->existsForOrder($order->getId());
    }
}
