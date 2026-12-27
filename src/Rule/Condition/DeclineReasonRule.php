<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Rule\DeclineReason;

final class DeclineReasonRule extends PaymentChoiceRule
{
    public const RULE_NAME = 'aaixStripeDeclineReason';

    protected static function options(): array
    {
        return array_column(DeclineReason::cases(), 'value');
    }

    protected function actual(Payment $payment): ?string
    {
        return DeclineReason::of($payment->failureReason)?->value;
    }
}
