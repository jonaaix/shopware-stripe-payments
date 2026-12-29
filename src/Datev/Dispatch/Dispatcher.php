<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Datev\DatevExporter;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\HttpException;

final readonly class Dispatcher
{
    private const MAX_ATTEMPTS = 3;
    private const MINUTES_BETWEEN_ATTEMPTS = 15;
    private const MINUTES_UNTIL_INTERRUPTED = 60;
    private const DISPATCHES_PER_RUN = 20;

    public function __construct(
        private AccountRepository $accounts,
        private DispatchScheduleRepository $schedules,
        private DispatchRepository $dispatches,
        private DatevExporter $exporter,
        private DispatchMailer $mailer,
        private FailureNotifier $notifier,
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function run(\DateTimeImmutable $now): void
    {
        foreach ($this->dispatches->interrupted($now->modify('-' . self::MINUTES_UNTIL_INTERRUPTED . ' minutes')) as $dispatch) {
            // Not repeated, because the e-mail may have gone out and the bookings would arrive twice.
            $this->fail($dispatch, DispatchException::interrupted(), null);
        }
        foreach ($this->schedules->active() as $accountId => $schedule) {
            while ($schedule->dueAt() <= $now && $this->plan($accountId, $schedule, $now)) {
                $schedule = $schedule->afterNextPeriod();
            }
        }
        foreach ($this->dispatches->due($now, self::DISPATCHES_PER_RUN) as $dispatch) {
            $isLastAttempt = $dispatch->attempts + 1 >= self::MAX_ATTEMPTS;
            $this->attempt($dispatch, $now, $isLastAttempt ? null : $now->modify('+' . self::MINUTES_BETWEEN_ATTEMPTS . ' minutes'));
        }
    }

    /**
     * @param list<string> $recipients
     */
    public function sendAgain(Dispatch $dispatch, array $recipients, string $sentBy, \DateTimeImmutable $now): Dispatch
    {
        RecipientList::assertValid($recipients);
        if (\in_array($dispatch->status, [DispatchStatus::Waiting, DispatchStatus::Sending], true)) {
            throw DispatchException::stillRunning();
        }
        if ($dispatch->status === DispatchStatus::Empty) {
            throw DispatchException::nothingToSend();
        }
        $repeated = $this->dispatches->create($dispatch->accountId, $dispatch->period, $recipients, $sentBy, $now, $this->dispatches->export($dispatch->id));
        $this->attempt($repeated, $now, null);

        return $this->dispatches->get($repeated->id);
    }

    private function plan(string $accountId, DispatchSchedule $schedule, \DateTimeImmutable $now): bool
    {
        return $this->connection->transactional(function () use ($accountId, $schedule, $now): bool {
            if (!$this->schedules->advance($accountId, $schedule)) {
                return false;
            }
            $this->dispatches->create($accountId, $schedule->nextPeriod(), $schedule->recipients, null, $now);

            return true;
        });
    }

    private function attempt(Dispatch $dispatch, \DateTimeImmutable $now, ?\DateTimeImmutable $nextAttemptAt): void
    {
        if (!$this->dispatches->claim($dispatch->id, $now)) {
            return;
        }
        try {
            $account = $this->accounts->get($dispatch->accountId);
            $export = $this->dispatches->export($dispatch->id);
            if ($export === null) {
                $export = $this->exporter->export($account, $dispatch->period);
                $this->dispatches->keepExport($dispatch->id, $export);
            }
            if ($export->bookingCount === 0) {
                $this->dispatches->finish($dispatch->id, DispatchStatus::Empty);

                return;
            }
            $this->mailer->send($account, $dispatch->period, $export, $dispatch->recipients, $dispatch->id);
        } catch (\Throwable $e) {
            $this->fail($dispatch, $e, $nextAttemptAt);

            return;
        }
        $this->dispatches->finish($dispatch->id, DispatchStatus::Sent);
    }

    private function fail(Dispatch $dispatch, \Throwable $reason, ?\DateTimeImmutable $nextAttemptAt): void
    {
        $this->logger->error('A DATEV file was not sent.', ['dispatch' => $dispatch->id, 'reason' => $reason->getMessage()]);
        $isKnown = $reason instanceof HttpException;
        $this->dispatches->fail($dispatch->id, $isKnown ? $reason->getErrorCode() : 'unknown', $isKnown ? array_map(strval(...), $reason->getParameters()) : [], $nextAttemptAt);
        if ($nextAttemptAt === null && $dispatch->sentBy === null) {
            $this->notifier->notify($dispatch);
        }
    }
}
