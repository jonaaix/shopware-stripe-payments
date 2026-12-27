<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class TransactionException extends HttpException
{
    public static function unreadable(string $reason): self
    {
        return new self(Response::HTTP_BAD_GATEWAY, 'AAIX_STRIPE__TRANSACTIONS_UNREADABLE', 'Stripe did not return the transactions: {{ reason }}', ['reason' => $reason]);
    }

    public static function invalidPeriod(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__INVALID_PERIOD', 'The period needs a first and a last day in the right order and a valid time zone.');
    }
}
