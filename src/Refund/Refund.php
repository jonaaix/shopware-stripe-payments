<?php declare(strict_types=1);

namespace Aaix\StripePayments\Refund;

final readonly class Refund
{
    public const REQUEST_KEY = 'aaix_refund_request';

    public function __construct(
        public string $ref,
        public RefundStatus $status,
        public int $amount,
        public string $currency,
        public ?string $reason,
        public ?string $failureReason,
        public ?string $requestRef,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<string, mixed> $refund
     */
    public static function fromStripe(array $refund): self
    {
        return new self(
            $refund['id'],
            RefundStatus::from($refund['status'] ?? RefundStatus::Pending->value),
            (int) $refund['amount'],
            strtoupper($refund['currency']),
            $refund['reason'] ?? null,
            $refund['failure_reason'] ?? null,
            $refund['metadata'][self::REQUEST_KEY] ?? null,
            new \DateTimeImmutable('@' . $refund['created']),
        );
    }
}
