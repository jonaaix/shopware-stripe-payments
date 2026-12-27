<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

final readonly class NextStep
{
    public const REDIRECT = 'redirect';
    public const INSTRUCTIONS = 'instructions';
    public const APPROVE = 'approve';

    private const INSTRUCTION_URLS = ['hosted_voucher_url', 'hosted_instructions_url', 'hosted_verification_url'];

    public function __construct(
        public string $kind,
        public ?string $url = null,
    ) {
    }

    /**
     * @param array<string, mixed>|null $nextAction
     */
    public static function fromStripe(?array $nextAction): ?self
    {
        if ($nextAction === null) {
            return null;
        }
        $details = $nextAction[$nextAction['type']] ?? [];
        if (isset($details['url'])) {
            return new self(self::REDIRECT, $details['url']);
        }
        foreach (self::INSTRUCTION_URLS as $key) {
            if (isset($details[$key])) {
                return new self(self::INSTRUCTIONS, $details[$key]);
            }
        }

        return new self(self::APPROVE);
    }

    /**
     * @param array{kind: string, url: string|null}|null $data
     */
    public static function fromArray(?array $data): ?self
    {
        return $data === null ? null : new self($data['kind'], $data['url']);
    }
}
