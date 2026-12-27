<?php declare(strict_types=1);

namespace Aaix\StripePayments\Refund;

enum RefundStatus: string
{
    case Pending = 'pending';
    case RequiresAction = 'requires_action';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Canceled = 'canceled';
}
