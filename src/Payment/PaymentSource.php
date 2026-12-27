<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final readonly class PaymentSource
{
    public function __construct(
        public ?string $brand = null,
        public ?string $funding = null,
        public ?string $country = null,
        public ?string $wallet = null,
        public bool $isAuthenticated = false,
    ) {
    }

    /**
     * @param array<string, mixed> $details `payment_method_details` of a charge
     */
    public static function fromDetails(array $details): self
    {
        $type = $details['type'] ?? '';
        $data = $details[$type] ?? [];

        return new self(
            $data['brand'] ?? null,
            $data['funding'] ?? null,
            $data['country'] ?? null,
            $data['wallet']['type'] ?? ($type === 'link' ? 'link' : null),
            ($data['three_d_secure']['result'] ?? null) === 'authenticated',
        );
    }
}
