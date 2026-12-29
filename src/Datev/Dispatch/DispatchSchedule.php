<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Payout\BookingPeriod;

final readonly class DispatchSchedule
{
    private const MAX_DELAY_DAYS = 60;

    /**
     * @param list<string> $recipients
     * @param int          $delayDays between the last day of a period and its dispatch
     * @param string       $sendTime  as HH:MM in the time zone of the bookings
     * @param string       $nextDay   the first day that has not been dispatched yet
     */
    public function __construct(
        public bool $isActive,
        public array $recipients,
        public DispatchInterval $interval,
        public int $delayDays,
        public string $sendTime,
        public string $nextDay,
    ) {
        RecipientList::assertValid($recipients);
        if ($delayDays < 1 || $delayDays > self::MAX_DELAY_DAYS) {
            throw DispatchException::invalidSchedule('delayDays');
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $sendTime) !== 1) {
            throw DispatchException::invalidSchedule('sendTime');
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $nextDay);
        if ($day === false || $day->format('Y-m-d') !== $nextDay) {
            throw DispatchException::invalidSchedule('nextDay');
        }
    }

    public function nextPeriod(): BookingPeriod
    {
        return $this->interval->periodFrom(BookingPeriod::ofDays($this->nextDay, $this->nextDay)->days->firstDay);
    }

    public function dueAt(): \DateTimeImmutable
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $this->sendTime));

        return $this->nextPeriod()->days->lastDay->modify("+{$this->delayDays} days")->setTime($hour, $minute);
    }

    public function afterNextPeriod(): self
    {
        return new self(...[...get_object_vars($this), 'nextDay' => $this->nextPeriod()->days->lastDay->modify('+1 day')->format('Y-m-d')]);
    }
}
