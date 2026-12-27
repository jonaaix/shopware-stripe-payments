<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Account;

use Aaix\StripePayments\Account\AccountException;
use Aaix\StripePayments\Account\ApiKeyPair;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiKeyPairTest extends TestCase
{
    private const ACCOUNT_A = '51AAAAAAAAAAAAAAA';
    private const ACCOUNT_B = '51BBBBBBBBBBBBBBB';

    public function testAcceptsKeysOfOneAccount(): void
    {
        $keys = new ApiKeyPair('pk_live_' . self::ACCOUNT_A . '05wF', 'rk_live_' . self::ACCOUNT_A . 'dwxyz');

        self::assertTrue($keys->livemode);
        self::assertSame('wxyz', $keys->secretKeyHint());
    }

    #[DataProvider('unusableKeys')]
    public function testRejects(string $errorCode, string $publishableKey, string $secretKey): void
    {
        try {
            new ApiKeyPair($publishableKey, $secretKey);
            self::fail('The keys were accepted.');
        } catch (AccountException $e) {
            self::assertSame($errorCode, $e->getErrorCode());
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function unusableKeys(): iterable
    {
        yield 'swapped' => ['AAIX_STRIPE__INVALID_KEYS', 'sk_test_' . self::ACCOUNT_A, 'pk_test_' . self::ACCOUNT_A];
        yield 'test and live' => ['AAIX_STRIPE__MIXED_MODES', 'pk_test_' . self::ACCOUNT_A, 'sk_live_' . self::ACCOUNT_A];
        yield 'two accounts' => ['AAIX_STRIPE__MIXED_ACCOUNTS', 'pk_test_' . self::ACCOUNT_A, 'sk_test_' . self::ACCOUNT_B];
    }
}
