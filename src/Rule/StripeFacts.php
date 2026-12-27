<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\Payment\Payment;
use Shopware\Core\Checkout\Cart\Rule\CartRuleScope;
use Shopware\Core\Framework\Rule\RuleScope;

final readonly class StripeFacts
{
    public const KEY = 'aaix-stripe-facts';

    /**
     * @param list<string> $sourceCountryIds
     */
    public function __construct(
        public ?Account $account = null,
        public ?Payment $payment = null,
        public array $sourceCountryIds = [],
        public ?string $billingCountry = null,
        public CustomerHistory $history = new CustomerHistory(),
        public CustomerHistory $earlierHistory = new CustomerHistory(),
    ) {
    }

    public static function in(RuleScope $scope): ?self
    {
        if (!$scope instanceof CartRuleScope) {
            return null;
        }
        $facts = $scope->getCart()->getData()->get(self::KEY);

        return $facts instanceof self ? $facts : new self();
    }

    public function isForeignSource(): bool
    {
        $source = $this->payment?->source->country;

        return $source !== null && $this->billingCountry !== null && strcasecmp($source, $this->billingCountry) !== 0;
    }

    public function refundedAmount(): ?float
    {
        return $this->payment === null ? null : MinorUnits::toAmount($this->payment->amountRefunded, $this->payment->currency);
    }

    public function feeAmount(): ?float
    {
        $fee = $this->payment?->fee;

        return $fee === null ? null : MinorUnits::toAmount($fee, (string) $this->payment->settlementCurrency);
    }

    public function refundedShare(): ?float
    {
        return self::share($this->payment?->amountRefunded, $this->payment?->amountReceived);
    }

    public function feeShare(): ?float
    {
        $fee = $this->payment?->fee;

        return $fee === null ? null : self::share($fee, $fee + (int) $this->payment->net);
    }

    private static function share(?int $part, ?int $whole): ?float
    {
        return $part === null || $whole === null || $whole <= 0 ? null : round($part / $whole * 100, 2);
    }
}
