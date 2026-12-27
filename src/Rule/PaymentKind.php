<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

enum PaymentKind: string
{
    private const CONFIRMED_LATER = [
        'sepa_debit', 'customer_balance', 'multibanco', 'bacs_debit', 'us_bank_account', 'au_becs_debit', 'payto', 'nz_bank_account', 'konbini', 'boleto', 'oxxo',
    ];
    private const PAY_LATER = ['klarna', 'billie', 'scalapay', 'alma', 'sequra', 'afterpay_clearpay', 'affirm', 'zip', 'sunbit'];
    private const WALLETS = [
        'apple_pay', 'google_pay', 'link', 'paypal', 'amazon_pay', 'revolut_pay', 'satispay', 'mobilepay', 'cashapp',
        'alipay', 'wechat_pay', 'grabpay', 'paypay', 'kakao_pay', 'naver_pay', 'payco', 'samsung_pay',
    ];

    case Instant = 'instant';
    case ConfirmedLater = 'confirmed_later';
    case PayLater = 'pay_later';
    case Wallet = 'wallet';

    /**
     * @return list<self>
     */
    public static function ofType(string $methodType): array
    {
        return array_values(array_filter([
            \in_array($methodType, self::CONFIRMED_LATER, true) ? self::ConfirmedLater : self::Instant,
            \in_array($methodType, self::PAY_LATER, true) ? self::PayLater : null,
            \in_array($methodType, self::WALLETS, true) ? self::Wallet : null,
        ]));
    }
}
