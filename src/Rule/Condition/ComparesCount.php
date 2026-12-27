<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;

trait ComparesCount
{
    public function __construct(protected string $operator = self::OPERATOR_GTE, protected ?int $count = null)
    {
        parent::__construct();
    }

    public function getConstraints(): array
    {
        return ['operator' => RuleConstraints::numericOperators(false), 'count' => RuleConstraints::int()];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->operatorSet(RuleConfig::OPERATOR_SET_NUMBER)->intField('count');
    }

    private function compares(int $actual): bool
    {
        return RuleComparison::numeric($actual, $this->count, $this->operator);
    }
}
