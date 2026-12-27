<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Subscription;

use Aaix\StripePayments\Subscription\SubscriptionContext;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\Cart\Recurring\RecurringDataStruct;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

final class SubscriptionContextTest extends TestCase
{
    public function testReadsTheSubscriptionsOfAPayment(): void
    {
        $several = new class('sub_1', new \DateTimeImmutable()) extends RecurringDataStruct {
            /**
             * @return EntityCollection<ArrayEntity>
             */
            public function getSubscriptions(): EntityCollection
            {
                return new EntityCollection([new ArrayEntity(['id' => 'sub_1']), new ArrayEntity(['id' => 'sub_2'])]);
            }
        };

        self::assertSame([], SubscriptionContext::subscriptionIds(new PaymentTransactionStruct('t')));
        self::assertSame(['sub_1'], SubscriptionContext::subscriptionIds(new PaymentTransactionStruct('t', null, new RecurringDataStruct('sub_1', new \DateTimeImmutable()))));
        self::assertSame(['sub_1', 'sub_2'], SubscriptionContext::subscriptionIds(new PaymentTransactionStruct('t', null, $several)));
    }

    public function testRecognisesASubscriptionCheckout(): void
    {
        self::assertFalse(SubscriptionContext::isActiveIn($this->context([])));
        self::assertTrue(SubscriptionContext::isActiveIn($this->context(['subscription' => new ArrayStruct()])));
        self::assertFalse(SubscriptionContext::isActiveIn($this->context(['subscriptionManagedContexts' => new ArrayStruct([])])));
        self::assertTrue(SubscriptionContext::isActiveIn($this->context(['subscriptionManagedContexts' => new ArrayStruct(['plan' => 'monthly'])])));
    }

    /**
     * @param array<string, ArrayStruct<mixed>> $extensions
     */
    private function context(array $extensions): SalesChannelContext
    {
        $context = $this->createStub(SalesChannelContext::class);
        $context->method('hasExtension')->willReturnCallback(static fn (string $name) => isset($extensions[$name]));
        $context->method('getExtension')->willReturnCallback(static fn (string $name) => $extensions[$name] ?? null);

        return $context;
    }
}
