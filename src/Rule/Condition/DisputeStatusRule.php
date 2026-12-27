<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Rule\DisputeProgress;

final class DisputeStatusRule extends PaymentChoiceRule
{
    public const RULE_NAME = 'aaixStripeDisputeStatus';

    protected static function options(): array
    {
        return array_column(DisputeProgress::cases(), 'value');
    }

    protected function actual(Payment $payment): ?string
    {
        return DisputeProgress::of($payment->disputeStatus)?->value;
    }
}
