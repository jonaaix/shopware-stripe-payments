<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleScope;

final class TestModeRule extends Rule
{
    use ComparesFlag;

    public const RULE_NAME = 'aaixStripeTestMode';

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && ($facts->account?->livemode === false) === $this->value;
    }
}
