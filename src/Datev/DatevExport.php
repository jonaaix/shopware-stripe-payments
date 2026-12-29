<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

final readonly class DatevExport
{
    /**
     * @param list<array{name: string, content: string}> $files        with the content in base64
     * @param int                                        $bookingCount in all files together
     */
    public function __construct(public array $files, public int $bookingCount)
    {
    }
}
