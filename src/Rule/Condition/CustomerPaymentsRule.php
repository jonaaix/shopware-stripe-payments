<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleScope;

final class CustomerPaymentsRule extends Rule
{
    use ComparesCount;

    public const RULE_NAME = 'aaixStripeCustomerPayments';

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && $this->compares($facts->earlierHistory->successes());
    }
}
