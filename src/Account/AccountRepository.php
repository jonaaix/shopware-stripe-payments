<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class AccountRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<Account>
     */
    public function all(): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative('SELECT * FROM aaix_stripe_account ORDER BY created_at'));
    }

    public function find(string $id): ?Account
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT * FROM aaix_stripe_account WHERE id = ?', [Uuid::fromHexToBytes($id)]);

        return $row === false ? null : self::hydrate($row);
    }

    public function get(string $id): Account
    {
        return $this->find($id) ?? throw AccountException::notFound();
    }

    public function forSalesChannel(string $salesChannelId): ?Account
    {
        $row = $this->connection->fetchAssociative(
            'SELECT account.* FROM aaix_stripe_account account
             INNER JOIN aaix_stripe_sales_channel assignment ON assignment.account_id = account.id
             WHERE assignment.sales_channel_id = ?',
            [Uuid::fromHexToBytes($salesChannelId)],
        );

        return $row === false ? null : self::hydrate($row);
    }

    public function save(Account $account): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $data = [
            'name' => $account->name,
            'account_ref' => $account->accountRef,
            'livemode' => (int) $account->livemode,
            'publishable_key' => $account->publishableKey,
            'secret_key' => $account->encryptedSecretKey,
            'secret_key_hint' => $account->secretKeyHint,
            'webhook_ref' => $account->webhookRef,
            'webhook_secret' => $account->encryptedWebhookSecret,
            'available_methods' => json_encode($account->availableMethods, \JSON_THROW_ON_ERROR),
            'synced_at' => $account->syncedAt?->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ];
        $id = Uuid::fromHexToBytes($account->id);

        if ($this->find($account->id) === null) {
            $this->connection->insert('aaix_stripe_account', ['id' => $id, 'created_at' => $now, ...$data]);

            return;
        }
        $this->connection->update('aaix_stripe_account', ['updated_at' => $now, ...$data], ['id' => $id]);
    }

    public function eventsReadUntil(string $id): \DateTimeImmutable
    {
        return new \DateTimeImmutable((string) $this->connection->fetchOne(
            'SELECT COALESCE(events_read_until, created_at) FROM aaix_stripe_account WHERE id = ?',
            [Uuid::fromHexToBytes($id)],
        ), new \DateTimeZone('UTC'));
    }

    public function markEventsRead(string $id, \DateTimeImmutable $until): void
    {
        $this->connection->update(
            'aaix_stripe_account',
            ['events_read_until' => $until->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT)],
            ['id' => Uuid::fromHexToBytes($id)],
        );
    }

    public function delete(string $id): void
    {
        try {
            $this->connection->delete('aaix_stripe_account', ['id' => Uuid::fromHexToBytes($id)]);
        } catch (ForeignKeyConstraintViolationException) {
            throw AccountException::inUse();
        }
    }

    public function hasPayments(string $id): bool
    {
        return (bool) $this->connection->fetchOne('SELECT 1 FROM aaix_stripe_payment WHERE account_id = ? LIMIT 1', [Uuid::fromHexToBytes($id)]);
    }

    public function assign(string $salesChannelId, ?string $accountId): void
    {
        $salesChannel = Uuid::fromHexToBytes($salesChannelId);
        if ($accountId === null) {
            $this->connection->delete('aaix_stripe_sales_channel', ['sales_channel_id' => $salesChannel]);

            return;
        }
        $this->connection->executeStatement(
            'INSERT INTO aaix_stripe_sales_channel (sales_channel_id, account_id) VALUES (:salesChannel, :account)
             ON DUPLICATE KEY UPDATE account_id = :account',
            ['salesChannel' => $salesChannel, 'account' => Uuid::fromHexToBytes($accountId)],
        );
    }

    /**
     * @return array<string, string> account id by sales channel id
     */
    public function assignments(): array
    {
        return $this->connection->fetchAllKeyValue('SELECT LOWER(HEX(sales_channel_id)), LOWER(HEX(account_id)) FROM aaix_stripe_sales_channel');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Account
    {
        return new Account(
            Uuid::fromBytesToHex($row['id']),
            $row['name'],
            $row['account_ref'],
            (bool) $row['livemode'],
            $row['publishable_key'],
            $row['secret_key'],
            $row['secret_key_hint'],
            $row['webhook_ref'],
            $row['webhook_secret'],
            json_decode($row['available_methods'], true, 512, \JSON_THROW_ON_ERROR),
            $row['synced_at'] === null ? null : new \DateTimeImmutable($row['synced_at']),
        );
    }
}
