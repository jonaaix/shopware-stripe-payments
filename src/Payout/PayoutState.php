<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

enum PayoutState: string
{
    case Complete = 'complete';
    case MissingOrder = 'missingOrder';
    case Manual = 'manual';
    case Reconciling = 'reconciling';
    case Failed = 'failed';
    case Unbalanced = 'unbalanced';
}
