<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;

final class CardFundingRule extends PaymentChoiceRule
{
    public const RULE_NAME = 'aaixStripeCardFunding';

    protected static function options(): array
    {
        return ['credit', 'debit', 'prepaid'];
    }

    protected function actual(Payment $payment): ?string
    {
        return $payment->source->funding;
    }
}
