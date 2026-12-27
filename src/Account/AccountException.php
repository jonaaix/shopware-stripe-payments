<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class AccountException extends HttpException
{
    public static function unreadableSecret(): self
    {
        return new self(
            Response::HTTP_INTERNAL_SERVER_ERROR,
            'AAIX_STRIPE__UNREADABLE_SECRET',
            'The stored Stripe key cannot be read. APP_SECRET has probably changed. Enter the keys again.',
        );
    }

    public static function invalidKeys(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__INVALID_KEYS', 'The keys do not have the format of Stripe API keys.');
    }

    public static function mixedModes(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__MIXED_MODES', 'One key is a test key, the other a live key.');
    }

    public static function mixedAccounts(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__MIXED_ACCOUNTS', 'The keys belong to different Stripe accounts.');
    }

    public static function differentAccount(): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            'AAIX_STRIPE__DIFFERENT_ACCOUNT',
            'The new keys belong to another Stripe account or mode. Connect them as a new account.',
        );
    }

    public static function rejected(string $reason): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__REJECTED', 'Stripe rejected the key: {{ reason }}', ['reason' => $reason]);
    }

    public static function inUse(): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            'AAIX_STRIPE__ACCOUNT_IN_USE',
            'The account has payments and cannot be deleted. Remove it from the sales channels instead.',
        );
    }

    public static function notFound(): self
    {
        return new self(Response::HTTP_NOT_FOUND, 'AAIX_STRIPE__ACCOUNT_NOT_FOUND', 'The Stripe account does not exist.');
    }
}
