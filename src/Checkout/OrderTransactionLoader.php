<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

final readonly class OrderTransactionLoader
{
    /**
     * @param EntityRepository<OrderTransactionCollection> $orderTransactionRepository
     */
    public function __construct(private EntityRepository $orderTransactionRepository)
    {
    }

    public function load(string $orderTransactionId, Context $context): OrderTransactionEntity
    {
        $criteria = (new Criteria([$orderTransactionId]))
            ->addAssociation('paymentMethod')
            ->addAssociation('order.currency')
            ->addAssociation('order.orderCustomer')
            ->addAssociation('order.billingAddress.country')
            ->addAssociation('order.billingAddress.countryState')
            ->addAssociation('order.deliveries.shippingOrderAddress.country')
            ->addAssociation('order.deliveries.shippingOrderAddress.countryState');
        $transaction = $this->orderTransactionRepository->search($criteria, $context)->getEntities()->first();

        if ($transaction === null || $transaction->getOrder() === null) {
            throw PaymentException::invalidTransaction($orderTransactionId);
        }

        return $transaction;
    }

    public function changePaymentMethod(string $orderTransactionId, string $paymentMethodId, Context $context): void
    {
        $this->orderTransactionRepository->update([['id' => $orderTransactionId, 'paymentMethodId' => $paymentMethodId]], $context);
    }
}
