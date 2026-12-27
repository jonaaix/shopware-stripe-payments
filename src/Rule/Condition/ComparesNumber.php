<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;

trait ComparesNumber
{
    public function __construct(protected string $operator = self::OPERATOR_GTE, protected ?float $value = null)
    {
        parent::__construct();
    }

    public function getConstraints(): array
    {
        return ['operator' => RuleConstraints::numericOperators(false), 'value' => RuleConstraints::float()];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->operatorSet(RuleConfig::OPERATOR_SET_NUMBER)->numberField('value');
    }

    private function compares(?float $actual): bool
    {
        return RuleComparison::numeric($actual, $this->value, $this->operator);
    }
}
