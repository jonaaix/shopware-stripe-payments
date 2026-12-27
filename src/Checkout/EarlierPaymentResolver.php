<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;

/**
 * Keeps an order from being charged twice.
 */
final readonly class EarlierPaymentResolver
{
    public function __construct(
        private PaymentRepository $payments,
        private PaymentSynchronizer $synchronizer,
    ) {
    }

    public function findCoveringPayment(string $orderId): ?Payment
    {
        foreach ($this->payments->forOrder($orderId) as $payment) {
            if ($payment->status->isClosed()) {
                continue;
            }
            $payment = $this->synchronizer->refresh($payment);
            if (!$payment->status->isCommitted() && !$payment->status->isClosed()) {
                $payment = $this->cancel($payment);
            }
            if ($payment->coversOrder()) {
                return $payment;
            }
        }

        return null;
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
            if ($payment->status->isCommitted() || $payment->status->isClosed()) {
                return $payment;
            }

            throw $e;
        }
    }
}
