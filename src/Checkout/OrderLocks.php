<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

final readonly class OrderLocks
{
    private const SECONDS = 300;

    public function __construct(private LockFactory $locks)
    {
    }

    public function acquire(string $orderId): LockInterface
    {
        $lock = $this->locks->createLock('aaix-stripe-order-' . $orderId, self::SECONDS);
        $lock->acquire(true);

        return $lock;
    }
}
