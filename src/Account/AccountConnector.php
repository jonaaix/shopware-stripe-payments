<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Api\StripeException;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class AccountConnector
{
    public function __construct(
        private AccountRepository $accounts,
        private StripeClientFactory $clients,
        private SecretCipher $cipher,
        private WebhookRegistrar $webhooks,
    ) {
    }

    public function connect(string $name, ApiKeyPair $keys): Account
    {
        $client = $this->clients->forKey($keys->secretKey);
        $account = $this->withStripeData(new Account(
            Uuid::randomHex(),
            $name,
            null,
            $keys->livemode,
            $keys->publishableKey,
            $this->cipher->encrypt($keys->secretKey),
            $keys->secretKeyHint(),
            null,
            null,
            [],
            null,
        ), $client);

        $account = $this->webhooks->register($account, $client);
        $this->accounts->save($account);

        return $account;
    }

    public function replaceKeys(Account $account, ApiKeyPair $keys): Account
    {
        $client = $this->clients->forKey($keys->secretKey);
        $updated = $this->withStripeData($account->with([
            'livemode' => $keys->livemode,
            'publishableKey' => $keys->publishableKey,
            'encryptedSecretKey' => $this->cipher->encrypt($keys->secretKey),
            'secretKeyHint' => $keys->secretKeyHint(),
        ]), $client);

        $isSameAccount = $updated->livemode === $account->livemode
            && ($updated->accountRef === $account->accountRef || $account->accountRef === null)
            && ApiKeyPair::mayShareAccount($updated->publishableKey, $account->publishableKey);
        if (!$isSameAccount) {
            throw AccountException::differentAccount();
        }

        $updated = $this->webhooks->register($updated, $client);
        $this->accounts->save($updated);

        return $updated;
    }

    public function refresh(Account $account): Account
    {
        $client = $this->clients->forAccount($account);
        $account = $this->webhooks->register($this->withStripeData($account, $client), $client);
        $this->accounts->save($account);

        return $account;
    }

    public function disconnect(Account $account): void
    {
        if ($this->accounts->hasPayments($account->id)) {
            throw AccountException::inUse();
        }

        try {
            $this->webhooks->remove($account, $this->clients->forAccount($account));
        } catch (AccountException) {
            // An unreadable key must not keep the account from being deleted.
        }
        $this->accounts->delete($account->id);
    }

    private function withStripeData(Account $account, StripeClient $client): Account
    {
        try {
            return $account->with([
                'accountRef' => $this->accountRef($client) ?? $account->accountRef,
                'availableMethods' => $this->availableMethods($client),
                'syncedAt' => new \DateTimeImmutable(),
            ]);
        } catch (StripeException $e) {
            throw AccountException::rejected($e->getMessage());
        }
    }

    private function accountRef(StripeClient $client): ?string
    {
        try {
            return (string) $client->get('account')['id'];
        } catch (StripeException $e) {
            if ($e->isPermissionDenied()) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * @return list<string>
     */
    private function availableMethods(StripeClient $client): array
    {
        $configurations = array_filter(
            $client->get('payment_method_configurations', ['limit' => 100])['data'] ?? [],
            static fn (array $configuration) => $configuration['active'] && $configuration['application'] === null,
        );
        usort($configurations, static fn (array $a, array $b) => $b['is_default'] <=> $a['is_default']);
        $methods = array_filter($configurations[0] ?? [], static fn (mixed $value) => \is_array($value) && ($value['available'] ?? false) === true);

        return array_keys($methods);
    }
}
