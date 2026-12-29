<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

enum DispatchStatus: string
{
    case Waiting = 'waiting';
    case Sending = 'sending';
    case Sent = 'sent';
    case Empty = 'empty';
    case Failed = 'failed';
}
