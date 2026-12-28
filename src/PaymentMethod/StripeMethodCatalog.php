<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

final class StripeMethodCatalog
{
    private const EU_COUNTRIES = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'];

    /**
     * @var array<string, StripeMethod>|null
     */
    private ?array $methods = null;

    /**
     * @return array<string, StripeMethod> by Stripe type, in the order they are offered
     */
    public function all(): array
    {
        return $this->methods ??= array_column(self::definitions(), null, 'type');
    }

    public function find(string $type): ?StripeMethod
    {
        return $this->all()[$type] ?? null;
    }

    public function findByTechnicalName(?string $technicalName): ?StripeMethod
    {
        return $technicalName !== null && str_starts_with($technicalName, StripeMethod::TECHNICAL_NAME_PREFIX)
            ? $this->find(substr($technicalName, \strlen(StripeMethod::TECHNICAL_NAME_PREFIX)))
            : null;
    }

    public function findByPaymentMethodId(string $paymentMethodId): ?StripeMethod
    {
        foreach ($this->all() as $method) {
            if ($method->paymentMethodId() === $paymentMethodId) {
                return $method;
            }
        }

        return null;
    }

    /**
     * @return list<StripeMethod>
     */
    private static function definitions(): array
    {
        return [
            new StripeMethod('card', [
                    'en' => 'Credit or debit card',
                    'de' => 'Kredit- oder Debitkarte',
                    'cs' => 'Platební karta',
                    'es' => 'Tarjeta de crédito o débito',
                    'fr' => 'Carte bancaire',
                    'hu' => 'Bankkártya',
                    'it' => 'Carta di credito o debito',
                    'nl' => 'Creditcard of debitcard',
                    'pl' => 'Karta kredytowa lub debetowa',
                    'pt' => 'Cartão de crédito ou débito',
                    'ro' => 'Card de credit sau debit',
                    'tr' => 'Kredi veya banka kartı',
                ], collectsDetails: true, isReusable: true),
            new StripeMethod('apple_pay', ['en' => 'Apple Pay'], collectsDetails: true, wallet: 'applePay', isReusable: true),
            new StripeMethod('google_pay', ['en' => 'Google Pay'], collectsDetails: true, wallet: 'googlePay', isReusable: true),
            new StripeMethod('link', ['en' => 'Link'], collectsDetails: true, wallet: 'link', isReusable: true),
            new StripeMethod('sepa_debit', [
                    'en' => 'SEPA Direct Debit',
                    'de' => 'SEPA-Lastschrift',
                    'cs' => 'SEPA inkaso',
                    'es' => 'Adeudo directo SEPA',
                    'fr' => 'Prélèvement SEPA',
                    'hu' => 'SEPA beszedés',
                    'it' => 'Addebito diretto SEPA',
                    'nl' => 'SEPA-incasso',
                    'pl' => 'Polecenie zapłaty SEPA',
                    'pt' => 'Débito direto SEPA',
                    'ro' => 'Debit direct SEPA',
                    'tr' => 'SEPA otomatik ödeme',
                ], collectsDetails: true, currencies: ['EUR'], isReusable: true),
            new StripeMethod('paypal', ['en' => 'PayPal'], currencies: ['AUD', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'NOK', 'NZD', 'PLN', 'SEK', 'SGD', 'USD'], isReusable: true),
            new StripeMethod('klarna', ['en' => 'Klarna'], currencies: ['AUD', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'NOK', 'NZD', 'PLN', 'RON', 'SEK', 'USD'], countries: ['AT', 'AU', 'BE', 'CA', 'CH', 'CZ', 'DE', 'DK', 'ES', 'FI', 'FR', 'GB', 'GR', 'IE', 'IT', 'NL', 'NO', 'NZ', 'PL', 'PT', 'RO', 'SE', 'US']),
            new StripeMethod('billie', ['en' => 'Billie'], currencies: ['CHF', 'DKK', 'EUR', 'GBP', 'NOK', 'SEK'], countries: ['AT', 'CH', 'DE', 'DK', 'ES', 'FI', 'FR', 'GB', 'NL', 'NO', 'SE'], companiesOnly: true),
            new StripeMethod('customer_balance', [
                    'en' => 'Bank transfer',
                    'de' => 'Banküberweisung',
                    'es' => 'Transferencia bancaria',
                    'fr' => 'Virement bancaire',
                    'it' => 'Bonifico bancario',
                    'nl' => 'Bankoverschrijving',
                    'pl' => 'Przelew bankowy',
                ], currencies: ['EUR']),
            new StripeMethod('ideal', ['en' => 'iDEAL | Wero'], currencies: ['EUR'], countries: ['NL'], isReusable: true),
            new StripeMethod('bancontact', ['en' => 'Bancontact'], currencies: ['EUR'], countries: ['BE']),
            new StripeMethod('eps', ['en' => 'EPS'], currencies: ['EUR'], countries: ['AT']),
            new StripeMethod('p24', ['en' => 'Przelewy24'], currencies: ['EUR', 'PLN'], countries: ['PL']),
            new StripeMethod('blik', ['en' => 'BLIK'], collectsDetails: true, currencies: ['PLN'], countries: ['PL']),
            new StripeMethod('twint', ['en' => 'TWINT'], currencies: ['CHF'], countries: ['CH']),
            new StripeMethod('amazon_pay', ['en' => 'Amazon Pay'], currencies: ['USD'], isReusable: true),
            new StripeMethod('revolut_pay', ['en' => 'Revolut Pay'], currencies: ['EUR', 'GBP', 'RON', 'HUF', 'PLN', 'DKK'], countries: [...self::EU_COUNTRIES, 'GB'], isReusable: true),
            new StripeMethod('pay_by_bank', [
                    'en' => 'Pay by Bank',
                    'de' => 'Bank-Login',
                    'es' => 'Pago desde el banco',
                    'fr' => 'Paiement par banque',
                    'it' => 'Pagamento tramite banca',
                    'nl' => 'Betalen via je bank',
                    'pl' => 'Płatność przez bank',
                ], currencies: ['EUR', 'GBP'], countries: ['FI', 'IE', 'GB']),
            new StripeMethod('multibanco', ['en' => 'Multibanco'], currencies: ['EUR'], countries: ['PT']),
            new StripeMethod('mb_way', ['en' => 'MB WAY'], collectsDetails: true, currencies: ['EUR'], countries: ['PT']),
            new StripeMethod('bizum', ['en' => 'Bizum'], collectsDetails: true, currencies: ['EUR'], countries: ['ES']),
            new StripeMethod('satispay', ['en' => 'Satispay'], currencies: ['EUR'], countries: ['IT']),
            new StripeMethod('scalapay', ['en' => 'Scalapay'], collectsDetails: true, currencies: ['EUR'], countries: ['ES', 'FR', 'IT', 'NL', 'PT']),
            new StripeMethod('alma', ['en' => 'Alma'], currencies: ['EUR'], countries: ['FR']),
            new StripeMethod('sequra', ['en' => 'SeQura'], collectsDetails: true, currencies: ['EUR'], countries: ['ES', 'FR', 'IT', 'PT']),
            new StripeMethod('mobilepay', ['en' => 'MobilePay'], currencies: ['DKK', 'EUR', 'NOK', 'SEK'], countries: ['DK', 'FI']),
            new StripeMethod('swish', ['en' => 'Swish'], currencies: ['SEK'], countries: ['SE']),
            new StripeMethod('bacs_debit', ['en' => 'Bacs Direct Debit'], collectsDetails: true, currencies: ['GBP'], countries: ['GB'], isReusable: true),
            new StripeMethod('afterpay_clearpay', ['en' => 'Afterpay / Clearpay'], currencies: ['AUD', 'CAD', 'NZD', 'GBP', 'USD'], countries: ['AU', 'CA', 'NZ', 'GB', 'US']),
            new StripeMethod('affirm', ['en' => 'Affirm'], currencies: ['CAD', 'USD'], countries: ['CA', 'US']),
            new StripeMethod('cashapp', ['en' => 'Cash App Pay'], currencies: ['USD'], countries: ['US'], isReusable: true),
            new StripeMethod('zip', ['en' => 'Zip'], collectsDetails: true, currencies: ['AUD', 'USD'], countries: ['AU', 'US']),
            new StripeMethod('sunbit', ['en' => 'Sunbit'], collectsDetails: true, currencies: ['USD'], countries: ['US']),
            new StripeMethod('us_bank_account', ['en' => 'ACH Direct Debit'], collectsDetails: true, currencies: ['USD'], countries: ['US'], isReusable: true),
            new StripeMethod('crypto', ['en' => 'Stablecoins'], collectsDetails: true, currencies: ['USD']),
            new StripeMethod('au_becs_debit', ['en' => 'BECS Direct Debit'], collectsDetails: true, currencies: ['AUD'], countries: ['AU'], isReusable: true),
            new StripeMethod('payto', ['en' => 'PayTo'], collectsDetails: true, currencies: ['AUD'], countries: ['AU']),
            new StripeMethod('nz_bank_account', ['en' => 'New Zealand BECS Direct Debit'], collectsDetails: true, currencies: ['NZD'], countries: ['NZ'], isReusable: true),
            new StripeMethod('alipay', ['en' => 'Alipay'], currencies: ['AUD', 'CAD', 'CNY', 'EUR', 'GBP', 'HKD', 'JPY', 'MYR', 'NZD', 'SGD', 'USD']),
            new StripeMethod('wechat_pay', ['en' => 'WeChat Pay'], currencies: ['AUD', 'CAD', 'CHF', 'CNY', 'DKK', 'EUR', 'GBP', 'HKD', 'JPY', 'NOK', 'SEK', 'SGD', 'USD']),
            new StripeMethod('grabpay', ['en' => 'GrabPay'], currencies: ['MYR', 'SGD'], countries: ['MY', 'SG']),
            new StripeMethod('fpx', ['en' => 'FPX'], collectsDetails: true, currencies: ['MYR'], countries: ['MY']),
            new StripeMethod('paynow', ['en' => 'PayNow'], currencies: ['SGD'], countries: ['SG']),
            new StripeMethod('promptpay', ['en' => 'PromptPay'], currencies: ['THB'], countries: ['TH']),
            new StripeMethod('konbini', ['en' => 'Konbini'], collectsDetails: true, currencies: ['JPY'], countries: ['JP']),
            new StripeMethod('paypay', ['en' => 'PayPay'], collectsDetails: true, currencies: ['JPY'], countries: ['JP']),
            new StripeMethod('kr_card', [
                    'en' => 'Korean card',
                    'de' => 'Koreanische Karte',
                    'es' => 'Tarjeta coreana',
                    'fr' => 'Carte coréenne',
                    'it' => 'Carta coreana',
                    'nl' => 'Koreaanse kaart',
                    'pl' => 'Karta koreańska',
                ], collectsDetails: true, currencies: ['KRW'], countries: ['KR']),
            new StripeMethod('kakao_pay', ['en' => 'Kakao Pay'], collectsDetails: true, currencies: ['KRW'], countries: ['KR']),
            new StripeMethod('naver_pay', ['en' => 'Naver Pay'], collectsDetails: true, currencies: ['KRW'], countries: ['KR']),
            new StripeMethod('payco', ['en' => 'PAYCO'], collectsDetails: true, currencies: ['KRW'], countries: ['KR']),
            new StripeMethod('samsung_pay', ['en' => 'Samsung Pay'], collectsDetails: true, currencies: ['KRW'], countries: ['KR']),
            new StripeMethod('upi', ['en' => 'UPI'], collectsDetails: true, currencies: ['INR'], countries: ['IN']),
            new StripeMethod('pix', ['en' => 'Pix'], collectsDetails: true, currencies: ['BRL'], countries: ['BR']),
            new StripeMethod('boleto', ['en' => 'Boleto'], collectsDetails: true, currencies: ['BRL'], countries: ['BR']),
            new StripeMethod('oxxo', ['en' => 'OXXO'], collectsDetails: true, currencies: ['MXN'], countries: ['MX']),
        ];
    }
}
