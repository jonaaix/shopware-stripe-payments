<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartDataCollectorInterface;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\Order\IdStruct;
use Shopware\Core\Checkout\Cart\Order\OrderConverter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('shopware.cart.collector')]
final readonly class StripeFactsCollector implements CartDataCollectorInterface
{
    public function __construct(private StripeFactsReader $facts)
    {
    }

    public function collect(CartDataCollection $data, Cart $original, SalesChannelContext $context, CartBehavior $behavior): void
    {
        $orderId = $original->getExtensionOfType(OrderConverter::ORIGINAL_ID, IdStruct::class)?->getId();
        $customerId = $context->getCustomer()?->getId();

        $data->set(StripeFacts::KEY, $orderId === null
            ? $this->facts->forCheckout($context->getSalesChannelId(), $customerId)
            : $this->facts->forOrder($orderId, $customerId));
    }
}
