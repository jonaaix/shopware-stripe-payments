<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;

final class RiskLevelRule extends PaymentChoiceRule
{
    public const RULE_NAME = 'aaixStripeRiskLevel';

    protected static function options(): array
    {
        return ['normal', 'elevated', 'highest', 'not_assessed'];
    }

    protected function actual(Payment $payment): ?string
    {
        return $payment->riskLevel;
    }
}
