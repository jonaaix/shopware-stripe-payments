<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

/**
 * What an earlier payment means for a new attempt to pay the same order.
 */
enum PaymentClaim: string
{
    case None = 'none';
    case Covers = 'covers';
    case NeedsReview = 'payment_needs_review';
    case BeingChecked = 'payment_being_checked';

    public function blocks(): bool
    {
        return $this === self::NeedsReview || $this === self::BeingChecked;
    }
}
