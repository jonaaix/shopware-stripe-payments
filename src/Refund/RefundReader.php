<?php declare(strict_types=1);

namespace Aaix\StripePayments\Refund;

use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentSynchronizer;

final readonly class RefundReader
{
    public function __construct(private PaymentSynchronizer $synchronizer)
    {
    }

    /**
     * @return list<Refund> newest first
     *
     * @throws StripeException
     */
    public function forPayment(Payment $payment): array
    {
        if ($payment->intentRef === null) {
            return [];
        }
        $client = $this->synchronizer->clientFor($payment);
        $query = ['payment_intent' => $payment->intentRef, 'limit' => 100];
        $refunds = [];

        do {
            $page = $client->get('refunds', $query);
            foreach ($page['data'] as $refund) {
                $refunds[] = Refund::fromStripe($refund);
                $query['starting_after'] = $refund['id'];
            }
        } while ($page['has_more']);

        return $refunds;
    }
}
