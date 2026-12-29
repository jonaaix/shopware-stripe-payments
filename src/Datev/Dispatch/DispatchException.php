<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class DispatchException extends HttpException
{
    public static function invalidSchedule(string $field): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__INVALID_DATEV_SCHEDULE', 'The setting "{{ field }}" of the DATEV dispatch is not valid.', ['field' => $field]);
    }

    public static function notFound(): self
    {
        return new self(Response::HTTP_NOT_FOUND, 'AAIX_STRIPE__DATEV_DISPATCH_NOT_FOUND', 'The DATEV dispatch does not exist.');
    }

    public static function nothingToSend(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__DATEV_NOTHING_TO_SEND', 'There are no bookings in this period.');
    }

    public static function stillRunning(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__DATEV_DISPATCH_RUNNING', 'This period is being sent right now.');
    }

    public static function deliveryDisabled(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__MAIL_DISABLED', 'The shop does not send e-mails at the moment.');
    }

    public static function missingTemplate(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__MAIL_TEMPLATE_MISSING', 'The mail template of the DATEV dispatch was deleted.');
    }

    public static function notSent(string $reason, ?\Throwable $previous = null): self
    {
        return new self(Response::HTTP_BAD_GATEWAY, 'AAIX_STRIPE__MAIL_NOT_SENT', 'The e-mail was not sent: {{ reason }}', ['reason' => $reason], $previous);
    }

    public static function interrupted(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__DATEV_DISPATCH_INTERRUPTED', 'The dispatch was interrupted. It is unclear whether the e-mail was sent.');
    }
}
