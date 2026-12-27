<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;

final class WalletRule extends PaymentChoiceRule
{
    public const RULE_NAME = 'aaixStripeWallet';

    protected static function options(): array
    {
        return ['apple_pay', 'google_pay', 'link', 'samsung_pay'];
    }

    protected function actual(Payment $payment): ?string
    {
        return $payment->source->wallet;
    }
}
