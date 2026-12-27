<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

final readonly class OrderReference
{
    /**
     * @param list<string> $invoiceNumbers the one that applies first, cancelled ones last
     */
    public function __construct(public array $invoiceNumbers, public ?string $customerNumber)
    {
    }
}
