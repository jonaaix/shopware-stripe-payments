<?php declare(strict_types=1);

namespace Aaix\StripePayments\Api;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\SecretCipher;
use GuzzleHttp\ClientInterface;

final readonly class StripeClientFactory
{
    public function __construct(private SecretCipher $cipher, private ClientInterface $http)
    {
    }

    public function forAccount(Account $account): StripeClient
    {
        return $this->forKey($this->cipher->decrypt($account->encryptedSecretKey));
    }

    public function forKey(#[\SensitiveParameter] string $secretKey): StripeClient
    {
        return new StripeClient($this->http, $secretKey);
    }
}
