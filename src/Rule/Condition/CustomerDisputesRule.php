<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleScope;

final class CustomerDisputesRule extends Rule
{
    use ComparesCount;

    public const RULE_NAME = 'aaixStripeCustomerDisputes';

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && $this->compares($facts->earlierHistory->disputes());
    }
}
