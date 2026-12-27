<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Account;

use Aaix\StripePayments\Account\AccountException;
use Aaix\StripePayments\Account\SecretCipher;
use PHPUnit\Framework\TestCase;

final class SecretCipherTest extends TestCase
{
    public function testRestoresTheSecretAndNeverRepeatsACiphertext(): void
    {
        $cipher = new SecretCipher('app-secret');

        self::assertSame('sk_test_1', $cipher->decrypt($cipher->encrypt('sk_test_1')));
        self::assertNotSame($cipher->encrypt('sk_test_1'), $cipher->encrypt('sk_test_1'));
        self::assertStringNotContainsString('sk_test_1', $cipher->encrypt('sk_test_1'));
    }

    public function testRejectsAnotherAppSecret(): void
    {
        $encrypted = (new SecretCipher('app-secret'))->encrypt('sk_test_1');

        $this->expectException(AccountException::class);
        (new SecretCipher('other-secret'))->decrypt($encrypted);
    }

    public function testRejectsAManipulatedValue(): void
    {
        $this->expectException(AccountException::class);
        (new SecretCipher('app-secret'))->decrypt('v1:' . base64_encode(str_repeat('x', 60)));
    }
}
