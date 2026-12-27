<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\FlowRule;
use Shopware\Core\Framework\Rule\RuleScope;

final class RefundedShareRule extends FlowRule
{
    use ComparesNumber;

    public const RULE_NAME = 'aaixStripeRefundedShare';

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && $this->compares($facts->refundedShare());
    }
}
