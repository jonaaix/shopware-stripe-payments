<?php declare(strict_types=1);

namespace Aaix\StripePayments\Webhook;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\WebhookRegistrar;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;

final readonly class MissedEventReader
{
    private const OVERLAP = '-5 minutes';
    private const RETRY_WINDOW = '-1 day';

    public function __construct(
        private AccountRepository $accounts,
        private StripeClientFactory $clients,
        private EventPaymentResolver $resolver,
        private PaymentSynchronizer $synchronizer,
        private LoggerInterface $logger,
    ) {
    }

    public function catchUp(\DateTimeImmutable $now, Context $context): void
    {
        foreach ($this->accounts->all() as $account) {
            try {
                $this->catchUpAccount($account, $now, $context);
            } catch (\Throwable $e) {
                $this->logger->error('The Stripe events could not be read.', ['accountId' => $account->id, 'reason' => $e->getMessage()]);
            }
        }
    }

    private function catchUpAccount(Account $account, \DateTimeImmutable $now, Context $context): void
    {
        $since = $this->accounts->eventsReadUntil($account->id);
        $isComplete = true;
        foreach ($this->affectedPayments($account, $since->modify(self::OVERLAP)) as $payment) {
            try {
                $this->synchronizer->sync($payment, $context);
            } catch (\Throwable $e) {
                $isComplete = false;
                $this->logger->error('A Stripe payment could not follow its events.', ['paymentIntent' => $payment->intentRef, 'reason' => $e->getMessage()]);
            }
        }

        if ($isComplete || $since < $now->modify(self::RETRY_WINDOW)) {
            $this->accounts->markEventsRead($account->id, $now);
        }
    }

    /**
     * @return array<string, Payment> by payment id
     */
    private function affectedPayments(Account $account, \DateTimeImmutable $since): array
    {
        $client = $this->clients->forAccount($account);
        $query = ['types' => WebhookRegistrar::EVENTS, 'created' => ['gte' => $since->getTimestamp()], 'limit' => 100];
        $payments = [];

        do {
            $page = $client->get('events', $query);
            foreach ($page['data'] as $event) {
                $payment = $this->resolver->resolve($account, $event);
                if ($payment !== null) {
                    $payments[$payment->id] = $payment;
                }
                $query['starting_after'] = $event['id'];
            }
        } while ($page['has_more']);

        return $payments;
    }
}
