<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Aaix\StripePayments\Webhook\MissedEventReader;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: ReconcilePaymentsTask::class)]
final class ReconcilePaymentsTaskHandler extends ScheduledTaskHandler
{
    private const PAYMENTS_PER_RUN = 50;

    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly PaymentRepository $payments,
        private readonly PaymentSynchronizer $synchronizer,
        private readonly MissedEventReader $missedEvents,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $context = Context::createCLIContext();
        $now = new \DateTimeImmutable();
        $this->missedEvents->catchUp($now, $context);

        foreach ($this->payments->dueForSync($now, self::PAYMENTS_PER_RUN) as $payment) {
            try {
                $this->synchronizer->sync($payment, $context);
            } catch (\Throwable $e) {
                $this->payments->retryLater($payment);
                $this->exceptionLogger->error('A Stripe payment could not be reconciled.', [
                    'paymentIntent' => $payment->intentRef,
                    'reason' => $e->getMessage(),
                ]);
            }
        }
    }
}
