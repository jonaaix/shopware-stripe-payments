<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Shopware\Core\Framework\Rule\RuleConfig;
use Shopware\Core\Framework\Rule\RuleConstraints;

trait ComparesFlag
{
    public function __construct(protected bool $value = false)
    {
        parent::__construct();
    }

    public function getConstraints(): array
    {
        return ['value' => RuleConstraints::bool(true)];
    }

    public function getConfig(): RuleConfig
    {
        return (new RuleConfig())->booleanField('value');
    }
}
