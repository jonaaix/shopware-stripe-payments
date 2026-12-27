<?php declare(strict_types=1);

namespace Aaix\StripePayments\Subscription;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class SubscriptionPaymentRepository
{
    public function __construct(
        private Connection $connection,
        private PaymentRepository $payments,
    ) {
    }

    /**
     * @param list<string> $subscriptionIds
     */
    public function assign(Payment $payment, array $subscriptionIds): void
    {
        foreach ($subscriptionIds as $subscriptionId) {
            $this->connection->insert('aaix_stripe_subscription_payment', [
                'subscription_id' => Uuid::fromHexToBytes($subscriptionId),
                'payment_id' => Uuid::fromHexToBytes($payment->id),
            ]);
        }
    }

    public function existsForOrder(string $orderId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM aaix_stripe_subscription_payment assignment
             INNER JOIN aaix_stripe_payment payment ON payment.id = assignment.payment_id
             WHERE payment.order_id = ? LIMIT 1',
            [Uuid::fromHexToBytes($orderId)],
        ) !== false;
    }

    public function latestSuccessful(string $subscriptionId, string $methodType): ?Payment
    {
        $id = $this->connection->fetchOne(
            'SELECT payment.id FROM aaix_stripe_subscription_payment assignment
             INNER JOIN aaix_stripe_payment payment ON payment.id = assignment.payment_id
             WHERE assignment.subscription_id = ? AND payment.method_type = ? AND payment.status IN (?)
             ORDER BY payment.created_at DESC LIMIT 1',
            [Uuid::fromHexToBytes($subscriptionId), $methodType, [PaymentStatus::Succeeded->value, PaymentStatus::Processing->value]],
            [2 => ArrayParameterType::STRING],
        );

        return $id === false ? null : $this->payments->find(Uuid::fromBytesToHex($id));
    }
}
