<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;

final class CustomerDeclinesRule extends Rule
{
    public const RULE_NAME = 'aaixStripeCustomerDeclines';

    private const PERIODS = ['1', '7', '30', '90', '365'];

    public function __construct(protected string $operator = self::OPERATOR_GTE, protected ?int $count = null, protected string $days = '30')
    {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && RuleComparison::numeric(
            $facts->history->declinesSince(new \DateTimeImmutable('-' . (int) $this->days . ' days')),
            $this->count,
            $this->operator,
        );
    }

    public function getConstraints(): array
    {
        return [
            'operator' => RuleConstraints::numericOperators(false),
            'count' => RuleConstraints::int(),
            'days' => RuleConstraints::choice(self::PERIODS),
        ];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->operatorSet(RuleConfig::OPERATOR_SET_NUMBER)->intField('count')->selectField('days', self::PERIODS);
    }
}
