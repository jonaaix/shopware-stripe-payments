<?php declare(strict_types=1);

namespace Aaix\StripePayments\Subscription;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentSynchronizer;

final readonly class SavedMethodReader
{
    public function __construct(
        private SubscriptionPaymentRepository $subscriptionPayments,
        private PaymentSynchronizer $synchronizer,
    ) {
    }

    /**
     * @param list<string> $subscriptionIds
     */
    public function read(array $subscriptionIds, string $methodType): SavedMethod
    {
        if ($subscriptionIds === []) {
            throw new SavedMethodException('The order does not belong to a subscription.');
        }

        $payments = [];
        foreach ($subscriptionIds as $subscriptionId) {
            $payment = $this->subscriptionPayments->latestSuccessful($subscriptionId, $methodType)
                ?? throw new SavedMethodException('No payment method is saved for the subscription.');
            $payments[$payment->id] = $payment;
        }

        $methods = [];
        foreach ($payments as $payment) {
            $method = $this->savedBy($payment);
            $methods[$method->methodRef] = $method;
        }
        if (\count($methods) > 1) {
            throw new SavedMethodException('The subscriptions of the order do not share one saved payment method.');
        }

        return reset($methods);
    }

    private function savedBy(Payment $payment): SavedMethod
    {
        $payment = $this->synchronizer->refresh($payment);
        if ($payment->hasOpenDispute() || $payment->disputeStatus === 'lost') {
            throw new SavedMethodException('The last payment of the subscription was charged back.');
        }

        $intent = $this->synchronizer->clientFor($payment)->get(
            'payment_intents/' . rawurlencode((string) $payment->intentRef),
            ['expand' => ['latest_charge']],
        );

        return SavedMethod::fromStripe($payment->accountId, $intent)
            ?? throw new SavedMethodException('The last payment of the subscription did not save its payment method.');
    }
}
