<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class SendDatevFilesTask extends ScheduledTask
{
    private const FIVE_MINUTES = 300;

    public static function getTaskName(): string
    {
        return 'aaix_stripe.send_datev_files';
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
