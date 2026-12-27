<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;

final class CardBrandRule extends PaymentChoiceRule
{
    public const RULE_NAME = 'aaixStripeCardBrand';

    protected static function options(): array
    {
        return ['visa', 'mastercard', 'amex', 'cartes_bancaires', 'diners', 'discover', 'eftpos_au', 'jcb', 'unionpay'];
    }

    protected function actual(Payment $payment): ?string
    {
        return $payment->source->brand;
    }
}
