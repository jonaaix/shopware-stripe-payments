<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\FlowRule;
use Shopware\Core\Framework\Rule\RuleScope;

abstract class PaymentChoiceRule extends FlowRule
{
    use ComparesChoice;

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);
        $actual = $facts?->payment === null ? null : $this->actual($facts->payment);

        return $facts !== null && $this->isOneOf($actual === null ? [] : [$actual]);
    }

    abstract protected function actual(Payment $payment): ?string;
}
