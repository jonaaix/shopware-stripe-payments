<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

final readonly class RecipientList
{
    private const MAX_RECIPIENTS = 10;

    /**
     * @param array<mixed> $recipients
     */
    public static function assertValid(array $recipients): void
    {
        $valid = array_filter($recipients, static fn (mixed $recipient) => \is_string($recipient) && filter_var($recipient, \FILTER_VALIDATE_EMAIL) !== false);
        if ($recipients === [] || !array_is_list($recipients) || \count($recipients) > self::MAX_RECIPIENTS || \count($valid) !== \count($recipients)) {
            throw DispatchException::invalidSchedule('recipients');
        }
    }
}
