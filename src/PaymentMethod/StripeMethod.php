<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

final readonly class StripeMethod
{
    public const TECHNICAL_NAME_PREFIX = 'aaix_stripe_';

    /**
     * @param array<string, string> $names name by language code, `en` is always present
     * @param list<string> $currencies empty when every currency is supported
     * @param list<string> $countries billing countries, empty when there is no restriction
     */
    public function __construct(
        public string $type,
        public array $names,
        public bool $collectsDetails = false,
        public array $currencies = [],
        public array $countries = [],
    ) {
    }

    public function technicalName(): string
    {
        return self::TECHNICAL_NAME_PREFIX . $this->type;
    }

    public function nameFor(string $localeCode): string
    {
        return $this->names[strtolower(substr($localeCode, 0, 2))] ?? $this->names['en'];
    }

    public function supports(string $currency, ?string $country): bool
    {
        $supportsCurrency = $this->currencies === [] || \in_array(strtoupper($currency), $this->currencies, true);
        $supportsCountry = $this->countries === [] || ($country !== null && \in_array(strtoupper($country), $this->countries, true));

        return $supportsCurrency && $supportsCountry;
    }
}
