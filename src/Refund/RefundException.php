<?php declare(strict_types=1);

namespace Aaix\StripePayments\Refund;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class RefundException extends HttpException
{
    public static function notRefundable(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__NOT_REFUNDABLE', 'The payment has no money that can be refunded.');
    }

    public static function invalidAmount(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__INVALID_REFUND_AMOUNT', 'The amount is not between zero and the refundable amount.');
    }

    public static function changedMeanwhile(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__REFUNDED_MEANWHILE', 'The refunded amount has changed in the meantime.');
    }

    public static function notCreated(string $reason): self
    {
        return new self(Response::HTTP_BAD_GATEWAY, 'AAIX_STRIPE__REFUND_NOT_CREATED', 'Nothing was refunded: {{ reason }}', ['reason' => $reason]);
    }

    public static function unknownOutcome(): self
    {
        return new self(
            Response::HTTP_BAD_GATEWAY,
            'AAIX_STRIPE__REFUND_UNKNOWN',
            'It is not known whether the refund was created. Repeating the same request does not refund twice.',
        );
    }

    public static function unreadable(string $reason): self
    {
        return new self(Response::HTTP_BAD_GATEWAY, 'AAIX_STRIPE__REFUNDS_UNREADABLE', 'Stripe did not return the refunds: {{ reason }}', ['reason' => $reason]);
    }
}
