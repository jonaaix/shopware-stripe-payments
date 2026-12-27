<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

use Aaix\StripePayments\Transaction\Period;
use Aaix\StripePayments\Transaction\TransactionException;

final readonly class BookingMonth
{
    // Fixed, so that a transaction around midnight is booked in the same month whoever exports it.
    private const TIMEZONE = 'Europe/Berlin';

    private function __construct(public string $value, public Period $period)
    {
    }

    public static function fromString(string $value): self
    {
        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            throw TransactionException::invalidPeriod();
        }

        return new self($value, Period::fromDays($value . '-01', date('Y-m-t', (int) strtotime($value . '-01')), self::TIMEZONE));
    }

    public static function dayOf(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone(new \DateTimeZone(self::TIMEZONE));
    }

    public function contains(\DateTimeImmutable $moment): bool
    {
        return self::dayOf($moment)->format('Y-m') === $this->value;
    }
}
