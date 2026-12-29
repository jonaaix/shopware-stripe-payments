<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Payout\BookingPeriod;

final readonly class Dispatch
{
    /**
     * @param list<string>               $recipients
     * @param string|null                $sentBy        name of the person, null when the schedule sent it
     * @param array<string, string>|null $failureValues for the message of the failure
     */
    public function __construct(
        public string $id,
        public string $accountId,
        public BookingPeriod $period,
        public array $recipients,
        public ?string $sentBy,
        public DispatchStatus $status,
        public int $attempts,
        public ?\DateTimeImmutable $nextAttemptAt,
        public ?int $bookingCount,
        public ?string $failureCode,
        public ?array $failureValues,
        public \DateTimeImmutable $startedAt,
    ) {
    }
}
