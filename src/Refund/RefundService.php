<?php declare(strict_types=1);

namespace Aaix\StripePayments\Refund;

use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Checkout\OrderLocks;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class RefundService
{
    private const NEEDS_CUSTOMER_EMAIL = ['konbini', 'promptpay'];

    public function __construct(
        private PaymentSynchronizer $synchronizer,
        private RefundReader $refunds,
        private OrderLocks $locks,
        private Connection $connection,
    ) {
    }

    public function refund(Payment $payment, int $amount, int $knownRefunded, RefundReason $reason, string $requestRef, Context $context): void
    {
        $lock = $this->locks->acquire($payment->orderId);

        try {
            if (!$this->wasAlreadyCreated($payment, $requestRef)) {
                $payment = $this->synchronizer->sync($payment, $context);
                self::assertRefundable($payment, $amount, $knownRefunded);
                $this->create($payment, $amount, $reason, $requestRef);
            }
        } catch (StripeException $e) {
            throw $e->isOutcomeUnknown ? RefundException::unknownOutcome() : RefundException::notCreated($e->getMessage());
        } finally {
            $lock->release();
        }

        try {
            $this->synchronizer->sync($payment, $context);
        } catch (StripeException) {
            throw RefundException::unknownOutcome();
        }
    }

    /**
     * @throws StripeException
     */
    private function wasAlreadyCreated(Payment $payment, string $requestRef): bool
    {
        return \in_array($requestRef, array_column($this->refunds->forPayment($payment), 'requestRef'), true);
    }

    private static function assertRefundable(Payment $payment, int $amount, int $knownRefunded): void
    {
        if ($payment->amountRefunded !== $knownRefunded) {
            throw RefundException::changedMeanwhile();
        }
        if ($payment->refundable() === 0) {
            throw RefundException::notRefundable();
        }
        if ($amount <= 0 || $amount > $payment->refundable()) {
            throw RefundException::invalidAmount();
        }
    }

    /**
     * @throws StripeException
     */
    private function create(Payment $payment, int $amount, RefundReason $reason, string $requestRef): void
    {
        $this->synchronizer->clientFor($payment)->post('refunds', array_filter([
            'payment_intent' => $payment->intentRef,
            'amount' => $amount,
            'reason' => $reason->value,
            'instructions_email' => \in_array($payment->methodType, self::NEEDS_CUSTOMER_EMAIL, true) ? $this->customerEmail($payment->orderId) : null,
            'metadata' => [PaymentSynchronizer::METADATA_KEY => $payment->id, Refund::REQUEST_KEY => $requestRef],
        ]), 'refund-' . $payment->id . '-' . $requestRef);
    }

    private function customerEmail(string $orderId): ?string
    {
        return $this->connection->fetchOne(
            'SELECT email FROM order_customer WHERE order_id = ? AND order_version_id = ? AND version_id = ?',
            [Uuid::fromHexToBytes($orderId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ) ?: null;
    }
}
