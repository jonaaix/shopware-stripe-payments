<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\FlowRule;
use Shopware\Core\Framework\Rule\RuleScope;

final class AuthenticatedRule extends FlowRule
{
    use ComparesFlag;

    public const RULE_NAME = 'aaixStripeAuthenticated';

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && ($facts->payment?->source->isAuthenticated === true) === $this->value;
    }
}
