<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentClaim;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentStatus;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\Account\Order\AccountEditOrderPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;
use Shopware\Storefront\Page\Page;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class CheckoutPageSubscriber implements EventSubscriberInterface
{
    public const CONFIG_EXTENSION = 'aaixStripeConfig';
    public const PAYMENT_EXTENSION = 'aaixStripePayment';

    public function __construct(
        private CheckoutConfigProvider $config,
        private PaymentRepository $payments,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutConfirmPageLoadedEvent::class => 'onConfirm',
            AccountEditOrderPageLoadedEvent::class => 'onEditOrder',
            CheckoutFinishPageLoadedEvent::class => 'onFinish',
        ];
    }

    public function onConfirm(CheckoutConfirmPageLoadedEvent $event): void
    {
        $page = $event->getPage();
        $this->addConfig($page, $this->config->forCheckout(
            $page->getPaymentMethods(),
            $page->getCart()->getPrice()->getTotalPrice(),
            $event->getSalesChannelContext(),
        ));
    }

    public function onEditOrder(AccountEditOrderPageLoadedEvent $event): void
    {
        $page = $event->getPage();
        $this->addConfig($page, $this->config->forOrder($page->getPaymentMethods(), $page->getOrder(), $event->getSalesChannelContext()));
        $payments = $this->payments->forOrder($page->getOrder()->getId());
        $amountDue = MinorUnits::fromAmount($page->getOrder()->getAmountTotal(), $payments[0]->currency ?? '');
        $claims = array_map(static fn (Payment $payment) => $payment->claimOn($amountDue), $payments);
        $obstacles = array_values(array_filter($claims, static fn (PaymentClaim $claim) => $claim->blocks()));
        $this->addPayment($page, $payments[0] ?? null, $obstacles[0] ?? null);
    }

    public function onFinish(CheckoutFinishPageLoadedEvent $event): void
    {
        $page = $event->getPage();
        $this->addPayment($page, $this->payments->forOrder($page->getOrder()->getId())[0] ?? null);
    }

    /**
     * @param array<string, mixed>|null $config
     */
    private function addConfig(Page $page, ?array $config): void
    {
        if ($config !== null) {
            $page->addExtension(self::CONFIG_EXTENSION, new ArrayStruct($config));
        }
    }

    private function addPayment(Page $page, ?Payment $payment, ?PaymentClaim $obstacle = null): void
    {
        if ($payment === null) {
            return;
        }
        $page->addExtension(self::PAYMENT_EXTENSION, new ArrayStruct([
            'methodLabel' => $payment->methodLabel,
            'failureReason' => $obstacle->value ?? $payment->failureReason,
            'isReceived' => $payment->status->isCommitted(),
            'nextStep' => $payment->status === PaymentStatus::RequiresAction ? $payment->nextStep : null,
        ]));
    }
}
