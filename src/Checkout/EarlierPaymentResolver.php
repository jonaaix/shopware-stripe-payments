<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentClaim;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;

/**
 * Keeps an order from being charged twice.
 */
final readonly class EarlierPaymentResolver
{
    public function __construct(
        private PaymentRepository $payments,
        private PaymentSynchronizer $synchronizer,
        private TransactionStateUpdater $states,
        private LoggerInterface $logger,
    ) {
    }

    public function findCoveringPayment(string $orderId, int $amountDue): ?Payment
    {
        foreach ($this->payments->forOrder($orderId) as $payment) {
            if ($payment->status->isClosed()) {
                continue;
            }
            $payment = $this->synchronizer->refresh($payment);
            if ($payment->status->isOpen() && !$payment->staysPayable() && !$payment->claimOn($amountDue)->blocks()) {
                $payment = $this->cancel($payment);
            }
            $claim = $payment->claimOn($amountDue);
            if ($claim === PaymentClaim::Covers) {
                return $payment;
            }
            if ($claim->blocks()) {
                throw new PaymentBlockedException($payment, $claim);
            }
        }

        return null;
    }

    public function closeOpenPayments(string $orderId, Context $context): void
    {
        foreach ($this->payments->forOrder($orderId) as $payment) {
            if (!$payment->status->isOpen()) {
                continue;
            }

            try {
                $current = $this->synchronizer->refresh($payment);
                $isLeft = $current->status->isOpen() && !$current->claimOn($current->amount)->blocks();
                if ($isLeft && !$current->staysPayable()) {
                    $this->cancel($current);
                }
                $this->synchronizer->sync($payment, $context);
                if ($isLeft && $current->staysPayable()) {
                    $this->states->leave($payment->orderTransactionId, $context);
                }
            } catch (StripeException $e) {
                $this->logger->error('An open Stripe payment could not be closed.', ['orderId' => $orderId, 'paymentIntent' => $payment->intentRef, 'reason' => $e->getMessage()]);
            }
        }
    }

    private function cancel(Payment $payment): Payment
    {
        $client = $this->synchronizer->clientFor($payment);

        try {
            $intent = $client->post('payment_intents/' . rawurlencode((string) $payment->intentRef) . '/cancel', [
                'cancellation_reason' => 'abandoned',
            ]);

            return $this->synchronizer->record($payment, $intent, $client);
        } catch (StripeException $e) {
            $payment = $this->synchronizer->refresh($payment);
            if (!$payment->status->isOpen()) {
                return $payment;
            }

            throw $e;
        }
    }
}
