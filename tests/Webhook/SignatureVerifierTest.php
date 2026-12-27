<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Webhook;

use Aaix\StripePayments\Webhook\InvalidSignatureException;
use Aaix\StripePayments\Webhook\SignatureVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SignatureVerifierTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const SECRET = 'whsec_test';
    private const PAYLOAD = '{"id":"evt_1"}';

    public function testAcceptsAValidSignatureAmongSeveral(): void
    {
        $this->expectNotToPerformAssertions();
        $this->verify('t=' . self::NOW . ',v1=' . str_repeat('0', 64) . ',v1=' . self::sign(self::NOW, self::SECRET));
    }

    #[DataProvider('forgedHeaders')]
    public function testRejects(string $header, string $payload = self::PAYLOAD): void
    {
        $this->expectException(InvalidSignatureException::class);
        $this->verify($header, $payload);
    }

    /**
     * @return iterable<string, array<string>>
     */
    public static function forgedHeaders(): iterable
    {
        yield 'missing header' => [''];
        yield 'other secret' => ['t=' . self::NOW . ',v1=' . self::sign(self::NOW, 'whsec_other')];
        yield 'changed payload' => ['t=' . self::NOW . ',v1=' . self::sign(self::NOW, self::SECRET), '{"id":"evt_2"}'];
        yield 'changed timestamp' => ['t=' . (self::NOW + 1) . ',v1=' . self::sign(self::NOW, self::SECRET)];
        yield 'replayed later' => ['t=' . (self::NOW - 301) . ',v1=' . self::sign(self::NOW - 301, self::SECRET)];
        yield 'test scheme only' => ['t=' . self::NOW . ',v0=' . self::sign(self::NOW, self::SECRET)];
    }

    private function verify(string $header, string $payload = self::PAYLOAD): void
    {
        (new SignatureVerifier())->verify($payload, $header, self::SECRET, new \DateTimeImmutable('@' . self::NOW));
    }

    private static function sign(int $timestamp, string $secret): string
    {
        return hash_hmac('sha256', $timestamp . '.' . self::PAYLOAD, $secret);
    }
}
