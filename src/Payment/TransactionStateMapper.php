<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;

final class TransactionStateMapper
{
    public static function targetState(Payment $payment): ?string
    {
        return match ($payment->status) {
            PaymentStatus::Succeeded => match (true) {
                $payment->hasOpenDispute() => OrderTransactionStates::STATE_CHARGEBACK,
                $payment->isFullyRefunded() => OrderTransactionStates::STATE_REFUNDED,
                $payment->amountRefunded > 0 => OrderTransactionStates::STATE_PARTIALLY_REFUNDED,
                default => OrderTransactionStates::STATE_PAID,
            },
            PaymentStatus::Processing => OrderTransactionStates::STATE_IN_PROGRESS,
            PaymentStatus::RequiresCapture => OrderTransactionStates::STATE_AUTHORIZED,
            PaymentStatus::RequiresAction => $payment->amountReceived > 0 ? OrderTransactionStates::STATE_PARTIALLY_PAID : OrderTransactionStates::STATE_UNCONFIRMED,
            PaymentStatus::RequiresPaymentMethod => $payment->failureReason === null ? null : OrderTransactionStates::STATE_FAILED,
            PaymentStatus::Canceled => OrderTransactionStates::STATE_CANCELLED,
            PaymentStatus::Created, PaymentStatus::Abandoned, PaymentStatus::RequiresConfirmation => null,
        };
    }
}
