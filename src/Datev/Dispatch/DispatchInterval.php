<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Payout\BookingPeriod;

enum DispatchInterval: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';

    public function periodFrom(\DateTimeImmutable $firstDay): BookingPeriod
    {
        $lastDay = match ($this) {
            self::Daily => $firstDay,
            self::Weekly => $firstDay->modify('+' . (7 - (int) $firstDay->format('N')) . ' days'),
            self::Monthly => $firstDay->modify('last day of this month'),
            self::Quarterly => $firstDay->setDate((int) $firstDay->format('Y'), 3 * (int) ceil((int) $firstDay->format('n') / 3), 1)->modify('last day of this month'),
        };

        return BookingPeriod::ofDays($firstDay->format('Y-m-d'), $lastDay->format('Y-m-d'));
    }

    public function startOf(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return match ($this) {
            self::Daily => $day,
            self::Weekly => $day->modify('-' . ((int) $day->format('N') - 1) . ' days'),
            self::Monthly => $day->modify('first day of this month'),
            self::Quarterly => $day->setDate((int) $day->format('Y'), 3 * intdiv((int) $day->format('n') - 1, 3) + 1, 1),
        };
    }

    /**
     * @param string|null $earliestDay the first day that no dispatch covers yet
     *
     * @return list<BookingPeriod> oldest first, up to the one after the current
     */
    public function selectablePeriods(\DateTimeImmutable $today, ?string $earliestDay): array
    {
        $day = $earliestDay === null ? $this->startOf($today->modify($this->lookBack())) : BookingPeriod::ofDays($earliestDay, $earliestDay)->days->firstDay;
        $periods = [];
        do {
            $periods[] = $period = $this->periodFrom($day);
            $day = $period->days->lastDay->modify('+1 day');
        } while ($period->days->firstDay <= $today);

        return $periods;
    }

    private function lookBack(): string
    {
        return match ($this) {
            self::Daily => '-1 month',
            self::Weekly => '-3 months',
            self::Monthly, self::Quarterly => '-1 year',
        };
    }
}
