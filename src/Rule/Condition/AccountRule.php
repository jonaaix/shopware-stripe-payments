<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;

final class AccountRule extends Rule
{
    public const RULE_NAME = 'aaixStripeAccount';

    /**
     * @param list<string> $accountIds
     */
    public function __construct(protected string $operator = self::OPERATOR_EQ, protected array $accountIds = [])
    {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && RuleComparison::uuids($facts->account === null ? [] : [$facts->account->id], $this->accountIds, $this->operator);
    }

    public function getConstraints(): array
    {
        return ['operator' => RuleConstraints::uuidOperators(false), 'accountIds' => RuleConstraints::uuids()];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->operatorSet(RuleConfig::OPERATOR_SET_STRING, isMatchAny: true)->selectField('accountIds', [], true);
    }
}
