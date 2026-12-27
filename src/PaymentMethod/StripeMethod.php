<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

use Shopware\Core\Framework\Uuid\Uuid;

final readonly class StripeMethod
{
    public const TECHNICAL_NAME_PREFIX = 'aaix_stripe_';

    /**
     * @param array<string, string> $names name by language code, `en` is always present
     * @param list<string> $currencies empty when every currency is supported
     * @param list<string> $countries billing countries, empty when there is no restriction
     * @param string|null $wallet name of the wallet in Stripe.js, for methods that are paid through its own button
     * @param bool $isReusable whether it can be charged again later without the customer
     */
    public function __construct(
        public string $type,
        public array $names,
        public bool $collectsDetails = false,
        public array $currencies = [],
        public array $countries = [],
        public ?string $wallet = null,
        public bool $companiesOnly = false,
        public bool $isReusable = false,
    ) {
    }

    public function technicalName(): string
    {
        return self::TECHNICAL_NAME_PREFIX . $this->type;
    }

    public function paymentMethodId(): string
    {
        return Uuid::fromStringToHex($this->technicalName());
    }

    /**
     * @return list<string>
     */
    public function intentTypes(): array
    {
        return match ($this->wallet) {
            null => [$this->type],
            // Stripe only shows the Link button when cards are allowed as well.
            'link' => ['card', 'link'],
            default => ['card'],
        };
    }

    public function needsRegisteredDomain(): bool
    {
        return $this->wallet !== null;
    }

    public function nameFor(string $localeCode): string
    {
        return $this->names[strtolower(substr($localeCode, 0, 2))] ?? $this->names['en'];
    }

    public function supports(string $currency, ?string $country, bool $isCompany): bool
    {
        $supportsCurrency = $this->currencies === [] || \in_array(strtoupper($currency), $this->currencies, true);
        $supportsCountry = $this->countries === [] || ($country !== null && \in_array(strtoupper($country), $this->countries, true));

        return $supportsCurrency && $supportsCountry && ($isCompany || !$this->companiesOnly);
    }
}
