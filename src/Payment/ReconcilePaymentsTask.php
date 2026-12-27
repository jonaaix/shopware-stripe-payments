<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class ReconcilePaymentsTask extends ScheduledTask
{
    private const FIVE_MINUTES = 300;

    public static function getTaskName(): string
    {
        return 'aaix_stripe.reconcile_payments';
    }

    public static function getDefaultInterval(): int
    {
        return self::FIVE_MINUTES;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
