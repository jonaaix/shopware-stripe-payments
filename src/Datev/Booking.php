<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

final readonly class Booking
{
    /**
     * @param int                   $amount  in cents, positive when the account is debited
     * @param array<string, string> $details by label
     */
    public function __construct(
        public int $amount,
        public int $account,
        public int $contraAccount,
        public \DateTimeImmutable $day,
        public string $openItemNumber,
        public string $text,
        public string $orderNumber,
        public string $payoutRef,
        public array $details,
    ) {
    }
}
