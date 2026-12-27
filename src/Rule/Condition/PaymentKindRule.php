<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule\Condition;

use Aaix\StripePayments\PaymentMethod\StripeMethod;
use Aaix\StripePayments\Rule\PaymentKind;
use Shopware\Core\Framework\Rule\Rule;
use Shopware\Core\Framework\Rule\RuleScope;

final class PaymentKindRule extends Rule
{
    use ComparesChoice;

    public const RULE_NAME = 'aaixStripePaymentKind';

    public function match(RuleScope $scope): bool
    {
        $technicalName = (string) $scope->getSalesChannelContext()->getPaymentMethod()->getTechnicalName();
        $kinds = str_starts_with($technicalName, StripeMethod::TECHNICAL_NAME_PREFIX)
            ? PaymentKind::ofType(substr($technicalName, \strlen(StripeMethod::TECHNICAL_NAME_PREFIX)))
            : [];

        return $this->isOneOf(array_column($kinds, 'value'));
    }

    protected static function options(): array
    {
        return array_column(PaymentKind::cases(), 'value');
    }
}
