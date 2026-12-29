<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

use Aaix\StripePayments\Transaction\Period;
use Aaix\StripePayments\Transaction\TransactionException;

final readonly class BookingPeriod
{
    // Fixed, so that a transaction around midnight is booked in the same period whoever exports it.
    private const TIMEZONE = 'Europe/Berlin';

    private function __construct(public Period $days)
    {
    }

    public static function ofMonth(string $month): self
    {
        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw TransactionException::invalidPeriod();
        }

        return self::ofDays($month . '-01', date('Y-m-t', (int) strtotime($month . '-01')));
    }

    public static function ofDays(string $firstDay, string $lastDay): self
    {
        return new self(Period::fromDays($firstDay, $lastDay, self::TIMEZONE));
    }

    public static function dayOf(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone(new \DateTimeZone(self::TIMEZONE));
    }

    public function contains(\DateTimeImmutable $moment): bool
    {
        ['gte' => $start, 'lt' => $end] = $this->days->toStripe();

        return $moment->getTimestamp() >= $start && $moment->getTimestamp() < $end;
    }

    public function firstDay(): string
    {
        return $this->days->firstDay->format('Y-m-d');
    }

    public function lastDay(): string
    {
        return $this->days->lastDay->format('Y-m-d');
    }

    public function label(): string
    {
        return match (true) {
            $this->firstDay() === $this->lastDay() => $this->firstDay(),
            $this->days->firstDay->format('d') === '01' && $this->lastDay() === $this->days->firstDay->format('Y-m-t') => $this->days->firstDay->format('Y-m'),
            default => $this->firstDay() . ' - ' . $this->lastDay(),
        };
    }

    /**
     * @return list<self>
     */
    public function byMonth(): array
    {
        $parts = [];
        for ($first = $this->days->firstDay; $first <= $this->days->lastDay; $first = $first->modify('first day of next month')) {
            $parts[] = self::ofDays($first->format('Y-m-d'), min($first->format('Y-m-t'), $this->lastDay()));
        }

        return $parts;
    }
}
