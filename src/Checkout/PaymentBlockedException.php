<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentClaim;

final class PaymentBlockedException extends \RuntimeException
{
    public function __construct(public readonly Payment $payment, public readonly PaymentClaim $claim)
    {
        parent::__construct(match ($claim) {
            PaymentClaim::BeingChecked => 'The outcome of an earlier payment is not known yet.',
            default => 'The order holds an earlier payment that does not match it.',
        });
    }
}
