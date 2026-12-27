<?php declare(strict_types=1);

namespace Aaix\StripePayments\Webhook;

final class SignatureVerifier
{
    private const TOLERANCE_SECONDS = 300;

    public function verify(string $payload, string $header, #[\SensitiveParameter] string $secret, \DateTimeImmutable $now): void
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || !ctype_digit($timestamp) || abs($now->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            throw new InvalidSignatureException('The webhook timestamp is missing or too old.');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new InvalidSignatureException('The webhook signature does not match.');
    }
}
