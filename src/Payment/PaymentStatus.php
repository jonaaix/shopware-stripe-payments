<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

enum PaymentStatus: string
{
    case Created = 'created';
    case Abandoned = 'abandoned';
    case RequiresPaymentMethod = 'requires_payment_method';
    case RequiresConfirmation = 'requires_confirmation';
    case RequiresAction = 'requires_action';
    case RequiresCapture = 'requires_capture';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Canceled = 'canceled';

    /**
     * @return list<self>
     */
    public static function undecided(): array
    {
        return [self::Created, self::RequiresConfirmation, self::RequiresAction, self::RequiresCapture, self::Processing];
    }

    public function isCommitted(): bool
    {
        return \in_array($this, [self::Succeeded, self::Processing, self::RequiresCapture], true);
    }

    public function isClosed(): bool
    {
        return \in_array($this, [self::Canceled, self::Abandoned], true);
    }

    public function isOpen(): bool
    {
        return !$this->isCommitted() && !$this->isClosed();
    }
}
