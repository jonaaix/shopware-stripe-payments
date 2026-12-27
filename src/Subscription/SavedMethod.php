<?php declare(strict_types=1);

namespace Aaix\StripePayments\Subscription;

final readonly class SavedMethod
{
    public function __construct(
        public string $accountId,
        public string $customerRef,
        public string $methodRef,
        public string $type,
    ) {
    }

    /**
     * @param array<string, mixed> $intent with its latest charge
     */
    public static function fromStripe(string $accountId, array $intent): ?self
    {
        $details = $intent['latest_charge']['payment_method_details'] ?? [];
        $type = $details['type'] ?? '';
        // Methods like iDEAL can only be used once and leave a direct debit behind for later payments.
        $directDebitRef = $details[$type]['generated_sepa_debit'] ?? null;
        $methodRef = $directDebitRef ?? $intent['payment_method'] ?? null;
        $customerRef = $intent['customer'] ?? null;

        return $type === '' || $methodRef === null || $customerRef === null
            ? null
            : new self($accountId, $customerRef, $methodRef, $directDebitRef === null ? $type : 'sepa_debit');
    }
}
