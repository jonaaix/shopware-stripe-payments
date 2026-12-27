<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class SecretCipher
{
    private const PREFIX = 'v1:';
    private const KEY_CONTEXT = 'aaix-stripe-payments';

    private string $key;

    public function __construct(
        #[\SensitiveParameter]
        #[Autowire(param: 'kernel.secret')]
        string $appSecret,
    ) {
        if ($appSecret === '') {
            throw new \LogicException('APP_SECRET must be set to store Stripe keys.');
        }
        $this->key = hash_hkdf('sha256', $appSecret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::KEY_CONTEXT);
    }

    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    public function decrypt(string $encrypted): string
    {
        $payload = str_starts_with($encrypted, self::PREFIX) ? base64_decode(substr($encrypted, \strlen(self::PREFIX)), true) : false;
        if ($payload === false || \strlen($payload) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw AccountException::unreadableSecret();
        }

        $plain = sodium_crypto_secretbox_open(
            substr($payload, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($payload, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($plain === false) {
            throw AccountException::unreadableSecret();
        }

        return $plain;
    }
}
