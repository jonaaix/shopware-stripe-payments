<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Shopware\Core\Checkout\Order\Event\OrderPaymentMethodChangedEvent;
use Shopware\Core\Checkout\Order\Event\OrderStateMachineStateChangeEvent;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Closes payments nobody waits for any more, so a voucher or an open bank page cannot bring in money later.
 */
final readonly class LeftPaymentSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private EarlierPaymentResolver $earlierPayments,
        private OrderLocks $locks,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            OrderPaymentMethodChangedEvent::class => 'onPaymentMethodChanged',
            'state_enter.order.state.cancelled' => 'onOrderCancelled',
        ];
    }

    public function onPaymentMethodChanged(OrderPaymentMethodChangedEvent $event): void
    {
        $this->close($event->getOrder()->getId(), $event->getContext());
    }

    public function onOrderCancelled(OrderStateMachineStateChangeEvent $event): void
    {
        $this->close($event->getOrder()->getId(), $event->getContext());
    }

    private function close(string $orderId, Context $context): void
    {
        $lock = $this->locks->acquire($orderId);

        try {
            $this->earlierPayments->closeOpenPayments($orderId, $context);
        } finally {
            $lock->release();
        }
    }
}
