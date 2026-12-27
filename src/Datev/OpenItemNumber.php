<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

enum OpenItemNumber: string
{
    case Invoice = 'invoice';
    case Order = 'order';
}
