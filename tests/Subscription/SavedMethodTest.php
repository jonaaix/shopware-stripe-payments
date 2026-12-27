<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Subscription;

use Aaix\StripePayments\Subscription\SavedMethod;
use PHPUnit\Framework\TestCase;

final class SavedMethodTest extends TestCase
{
    public function testUsesTheMethodOfThePayment(): void
    {
        $method = SavedMethod::fromStripe('account', self::intent('card', ['brand' => 'visa']));

        self::assertEquals(new SavedMethod('account', 'cus_1', 'pm_1', 'card'), $method);
    }

    public function testUsesTheDirectDebitThatIdealLeavesBehind(): void
    {
        $method = SavedMethod::fromStripe('account', self::intent('ideal', ['generated_sepa_debit' => 'pm_debit']));

        self::assertEquals(new SavedMethod('account', 'cus_1', 'pm_debit', 'sepa_debit'), $method);
    }

    public function testKnowsNothingWithoutACustomerOrACharge(): void
    {
        self::assertNull(SavedMethod::fromStripe('account', [...self::intent('card', []), 'customer' => null]));
        self::assertNull(SavedMethod::fromStripe('account', [...self::intent('card', []), 'latest_charge' => null]));
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return array<string, mixed>
     */
    private static function intent(string $type, array $details): array
    {
        return [
            'customer' => 'cus_1',
            'payment_method' => 'pm_1',
            'latest_charge' => ['payment_method_details' => ['type' => $type, $type => $details]],
        ];
    }
}
