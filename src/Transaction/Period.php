<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

final readonly class Period
{
    private function __construct(public \DateTimeImmutable $firstDay, public \DateTimeImmutable $lastDay)
    {
    }

    public static function fromDays(string $firstDay, string $lastDay, string $timezone): self
    {
        try {
            $zone = new \DateTimeZone($timezone);
        } catch (\Exception) {
            throw TransactionException::invalidPeriod();
        }
        $first = self::day($firstDay, $zone);
        $last = self::day($lastDay, $zone);

        return $first <= $last ? new self($first, $last) : throw TransactionException::invalidPeriod();
    }

    /**
     * @return array{gte: int, lt: int}
     */
    public function toStripe(): array
    {
        return ['gte' => $this->firstDay->getTimestamp(), 'lt' => $this->lastDay->modify('+1 day')->getTimestamp()];
    }

    /**
     * @return list<self>
     */
    public function split(int $days): array
    {
        $parts = [];
        for ($first = $this->firstDay; $first <= $this->lastDay; $first = $first->modify("+{$days} days")) {
            $parts[] = new self($first, min($first->modify('+' . ($days - 1) . ' days'), $this->lastDay));
        }

        return $parts;
    }

    private static function day(string $day, \DateTimeZone $timezone): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $timezone);

        return $date !== false && $date->format('Y-m-d') === $day ? $date : throw TransactionException::invalidPeriod();
    }
}
