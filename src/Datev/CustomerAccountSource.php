<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

enum CustomerAccountSource: string
{
    case Collective = 'collective';
    case CustomerNumber = 'customerNumber';
}
