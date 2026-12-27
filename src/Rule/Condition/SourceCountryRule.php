<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\Rule\StripeFacts;
use Shopware\Core\Framework\Rule\FlowRule;
use Shopware\Core\Framework\Rule\RuleComparison;
use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;
use Shopware\Core\Framework\Rule\RuleScope;
use Shopware\Core\System\Country\CountryDefinition;

final class SourceCountryRule extends FlowRule
{
    public const RULE_NAME = 'aaixStripeSourceCountry';

    /**
     * @param list<string> $countryIds
     */
    public function __construct(protected string $operator = self::OPERATOR_EQ, protected array $countryIds = [])
    {
        parent::__construct();
    }

    public function match(RuleScope $scope): bool
    {
        $facts = StripeFacts::in($scope);

        return $facts !== null && RuleComparison::uuids($facts->sourceCountryIds, $this->countryIds, $this->operator);
    }

    public function getConstraints(): array
    {
        return ['operator' => RuleConstraints::uuidOperators(false), 'countryIds' => RuleConstraints::uuids()];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())
            ->operatorSet(RuleConfig::OPERATOR_SET_STRING, isMatchAny: true)
            ->entitySelectField('countryIds', CountryDefinition::ENTITY_NAME, true);
    }
}
