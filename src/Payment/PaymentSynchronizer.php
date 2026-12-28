<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeClientFactory;
use Shopware\Core\Framework\Context;
use Symfony\Component\Lock\LockFactory;

final readonly class PaymentSynchronizer
{
    public const METADATA_KEY = 'aaix_payment_id';

    public const OUTCOME_WINDOW_SECONDS = 300;

    private const LOCK_SECONDS = 60;
    private const RECOVERY_WINDOW_SECONDS = 600;

    public function __construct(
        private PaymentRepository $payments,
        private AccountRepository $accounts,
        private StripeClientFactory $clients,
        private TransactionStateUpdater $states,
        private LockFactory $locks,
    ) {
    }

    public function sync(Payment $payment, Context $context): Payment
    {
        $lock = $this->locks->createLock('aaix-stripe-payment-' . $payment->id, self::LOCK_SECONDS);
        $lock->acquire(true);

        try {
            $current = $this->refresh($payment);
            if ($this->payments->leadingForTransaction($current->orderTransactionId)?->id === $current->id) {
                $this->states->follow($payment, $current, $context);
            }

            return $this->readSurplus($current);
        } finally {
            $lock->release();
        }
    }

    public function refresh(Payment $payment): Payment
    {
        $client = $this->clientFor($payment);
        $intent = $payment->intentRef === null
            ? $this->findLostIntent($payment, $client)
            : $client->get('payment_intents/' . rawurlencode($payment->intentRef), ['expand' => IntentSnapshot::EXPAND]);

        if ($intent !== null) {
            return $this->record($payment, $intent, $client);
        }
        // Stripe may still be working on a request whose answer was lost.
        $mayStillAppear = $payment->createdAt->getTimestamp() > time() - self::OUTCOME_WINDOW_SECONDS;

        return $mayStillAppear ? $payment : $this->payments->markFailed($payment, PaymentStatus::Abandoned, null);
    }

    /**
     * @param array<string, mixed> $intent
     */
    public function record(Payment $payment, array $intent, StripeClient $client): Payment
    {
        $snapshot = IntentSnapshot::fromStripe($intent);

        return $this->payments->record($payment, $snapshot, $snapshot->isDisputed ? $this->disputeStatus($snapshot->intentRef, $client) : null);
    }

    public function clientFor(Payment $payment): StripeClient
    {
        return $this->clients->forAccount($this->accounts->get($payment->accountId));
    }

    private function readSurplus(Payment $payment): Payment
    {
        // Money for a payment that is still open belongs to that payment.
        if (!$payment->staysPayable() || $payment->status->isOpen() || $payment->customerRef === null) {
            return $payment;
        }
        $balance = $this->clientFor($payment)->get('customers/' . rawurlencode($payment->customerRef) . '/cash_balance');
        $surplus = (int) ($balance['available'][strtolower($payment->currency)] ?? 0);

        return $surplus === $payment->surplus ? $payment : $this->payments->recordSurplus($payment, $surplus);
    }

    private function disputeStatus(string $intentRef, StripeClient $client): ?string
    {
        return $client->get('disputes', ['payment_intent' => $intentRef, 'limit' => 1])['data'][0]['status'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findLostIntent(Payment $payment, StripeClient $client): ?array
    {
        $query = [
            'created' => [
                'gte' => $payment->createdAt->getTimestamp() - self::RECOVERY_WINDOW_SECONDS,
                'lte' => $payment->createdAt->getTimestamp() + self::RECOVERY_WINDOW_SECONDS,
            ],
            'limit' => 100,
            'expand' => array_map(static fn (string $path) => 'data.' . $path, IntentSnapshot::EXPAND),
        ];

        do {
            $page = $client->get('payment_intents', $query);
            foreach ($page['data'] as $intent) {
                if (($intent['metadata'][self::METADATA_KEY] ?? null) === $payment->id) {
                    return $intent;
                }
                $query['starting_after'] = $intent['id'];
            }
        } while ($page['has_more']);

        return null;
    }
}
