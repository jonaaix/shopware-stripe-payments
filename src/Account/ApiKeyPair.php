<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

final readonly class ApiKeyPair
{
    private const ACCOUNT_FRAGMENT_LENGTH = 15;

    public bool $livemode;

    public function __construct(
        public string $publishableKey,
        #[\SensitiveParameter]
        public string $secretKey,
    ) {
        if (!preg_match('/^pk_(test|live)_(\w{10,})$/', $publishableKey, $publishable) || !preg_match('/^[sr]k_(test|live)_(\w{10,})$/', $secretKey, $secret)) {
            throw AccountException::invalidKeys();
        }
        if ($publishable[1] !== $secret[1]) {
            throw AccountException::mixedModes();
        }
        if (!self::mayShareAccount($publishableKey, $secretKey)) {
            throw AccountException::mixedAccounts();
        }
        $this->livemode = $secret[1] === 'live';
    }

    public function secretKeyHint(): string
    {
        return substr($this->secretKey, -4);
    }

    public static function mayShareAccount(string $firstKey, #[\SensitiveParameter] string $secondKey): bool
    {
        $first = self::accountFragment($firstKey);
        $second = self::accountFragment($secondKey);

        // Only keys starting with 51 carry the account they belong to, older ones cannot be compared.
        return $first === null || $second === null || $first === $second;
    }

    private static function accountFragment(#[\SensitiveParameter] string $key): ?string
    {
        return preg_match('/^\w{2}_(?:test|live)_51(\w{' . self::ACCOUNT_FRAGMENT_LENGTH . '})/', $key, $match) === 1 ? $match[1] : null;
    }
}
