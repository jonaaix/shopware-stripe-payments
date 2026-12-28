<?php declare(strict_types=1);

namespace Aaix\StripePayments\Webhook;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;

final readonly class EventPaymentResolver
{
    public function __construct(private PaymentRepository $payments)
    {
    }

    /**
     * @param array<string, mixed> $event
     */
    public function resolve(Account $account, array $event): ?Payment
    {
        $object = $event['data']['object'] ?? [];
        $intentRef = ($object['object'] ?? null) === 'payment_intent' ? $object['id'] : ($object['payment_intent'] ?? null);
        $payment = (\is_string($intentRef) ? $this->payments->findByIntent($intentRef) : null)
            ?? $this->payments->find((string) ($object['metadata'][PaymentSynchronizer::METADATA_KEY] ?? ''))
            ?? (($object['object'] ?? null) === 'customer_cash_balance_transaction' ? $this->payments->findByCustomer($object['customer']) : null);

        return $payment?->accountId === $account->id ? $payment : null;
    }
}
