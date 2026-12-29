<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: SendDatevFilesTask::class)]
final class SendDatevFilesTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(EntityRepository $scheduledTaskRepository, LoggerInterface $logger, private readonly Dispatcher $dispatcher)
    {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $this->dispatcher->run(new \DateTimeImmutable());
    }
}
