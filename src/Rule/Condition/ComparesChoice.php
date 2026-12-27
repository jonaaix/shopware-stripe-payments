<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\NotBlank;

trait ComparesChoice
{
    /**
     * @param list<string> $values
     */
    public function __construct(protected string $operator = self::OPERATOR_EQ, protected array $values = [])
    {
        parent::__construct();
    }

    public function getConstraints(): array
    {
        return [
            'operator' => RuleConstraints::stringOperators(false),
            'values' => [new NotBlank(), new Choice(choices: static::options(), multiple: true)],
        ];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->operatorSet(RuleConfig::OPERATOR_SET_STRING, isMatchAny: true)->selectField('values', static::options(), true);
    }

    /**
     * @return list<string>
     */
    abstract protected static function options(): array;

    /**
     * @param list<string> $actual
     */
    private function isOneOf(array $actual): bool
    {
        return RuleComparison::uuids($actual, $this->values, $this->operator);
    }
}
