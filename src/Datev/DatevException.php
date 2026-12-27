<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class DatevException extends HttpException
{
    public static function invalidProfile(string $field): self
    {
        return new self(Response::HTTP_BAD_REQUEST, 'AAIX_STRIPE__INVALID_DATEV_PROFILE', 'The DATEV setting "{{ field }}" is not valid.', ['field' => $field]);
    }

    public static function missingProfile(): self
    {
        return new self(Response::HTTP_CONFLICT, 'AAIX_STRIPE__MISSING_DATEV_PROFILE', 'The DATEV settings of this account are missing.');
    }

    public static function nothingToExport(): self
    {
        return new self(Response::HTTP_NOT_FOUND, 'AAIX_STRIPE__NOTHING_TO_EXPORT', 'There are no transactions in euros in this month.');
    }
}
