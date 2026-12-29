<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Aaix\StripePayments\Datev\DatevExport;
use Aaix\StripePayments\Payout\BookingPeriod;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class DispatchRepository
{
    private const COLUMNS = 'id, account_id, first_day, last_day, recipients, sent_by, status, attempts, next_attempt_at, booking_count,
        failure_code, failure_values, started_at';

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param list<string> $recipients
     */
    public function create(string $accountId, BookingPeriod $period, array $recipients, ?string $sentBy, \DateTimeImmutable $now, ?DatevExport $export = null): Dispatch
    {
        $id = Uuid::randomHex();
        $this->connection->insert('aaix_stripe_datev_dispatch', [
            'id' => Uuid::fromHexToBytes($id),
            'account_id' => Uuid::fromHexToBytes($accountId),
            'first_day' => $period->firstDay(),
            'last_day' => $period->lastDay(),
            'recipients' => json_encode($recipients, \JSON_THROW_ON_ERROR),
            'sent_by' => $sentBy,
            'status' => DispatchStatus::Waiting->value,
            'next_attempt_at' => self::store($now),
            'started_at' => self::store($now),
            'created_at' => self::store(new \DateTimeImmutable()),
        ]);
        if ($export !== null) {
            $this->keepExport($id, $export);
        }

        return $this->get($id);
    }

    public function get(string $id): Dispatch
    {
        return $this->find($id) ?? throw DispatchException::notFound();
    }

    public function find(string $id): ?Dispatch
    {
        $row = Uuid::isValid($id)
            ? $this->connection->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM aaix_stripe_datev_dispatch WHERE id = ?', [Uuid::fromHexToBytes($id)])
            : false;

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @return list<Dispatch> newest first
     */
    public function page(string $accountId, int $limit, int $offset): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . " FROM aaix_stripe_datev_dispatch WHERE account_id = ? ORDER BY created_at DESC, last_day DESC LIMIT {$limit} OFFSET {$offset}",
            [Uuid::fromHexToBytes($accountId)],
        ));
    }

    /**
     * @return list<Dispatch> the failed ones whose period has not been sent since, newest first
     */
    public function unresolved(string $accountId): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM aaix_stripe_datev_dispatch dispatch
             WHERE account_id = :account AND status = :failed AND NOT EXISTS (
                SELECT 1 FROM aaix_stripe_datev_dispatch other
                WHERE other.account_id = dispatch.account_id AND other.first_day = dispatch.first_day AND other.last_day = dispatch.last_day
                    AND other.id != dispatch.id AND (other.status != :failed OR other.created_at > dispatch.created_at)
             )
             ORDER BY last_day DESC',
            ['account' => Uuid::fromHexToBytes($accountId), 'failed' => DispatchStatus::Failed->value],
        ));
    }

    public function firstOpenDay(string $accountId): ?string
    {
        $lastDay = $this->connection->fetchOne('SELECT MAX(last_day) FROM aaix_stripe_datev_dispatch WHERE account_id = ?', [Uuid::fromHexToBytes($accountId)]);

        return $lastDay ? (new \DateTimeImmutable($lastDay))->modify('+1 day')->format('Y-m-d') : null;
    }

    public function export(string $id): ?DatevExport
    {
        $row = $this->connection->fetchAssociative('SELECT files, booking_count FROM aaix_stripe_datev_dispatch WHERE id = ? AND files IS NOT NULL', [Uuid::fromHexToBytes($id)]);

        return $row === false ? null : new DatevExport(json_decode($row['files'], true, 512, \JSON_THROW_ON_ERROR), (int) $row['booking_count']);
    }

    public function keepExport(string $id, DatevExport $export): void
    {
        $this->update($id, ['files' => json_encode($export->files, \JSON_THROW_ON_ERROR), 'booking_count' => $export->bookingCount]);
    }

    /**
     * @return list<Dispatch>
     */
    public function due(\DateTimeImmutable $now, int $limit): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . " FROM aaix_stripe_datev_dispatch WHERE status = ? AND next_attempt_at <= ? ORDER BY next_attempt_at, last_day LIMIT {$limit}",
            [DispatchStatus::Waiting->value, self::store($now)],
        ));
    }

    /**
     * @return list<Dispatch> whose process ended without a result
     */
    public function interrupted(\DateTimeImmutable $startedBefore): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM aaix_stripe_datev_dispatch WHERE status = ? AND started_at < ?',
            [DispatchStatus::Sending->value, self::store($startedBefore)],
        ));
    }

    /**
     * @return bool false when another process sends it already
     */
    public function claim(string $id, \DateTimeImmutable $now): bool
    {
        return (bool) $this->connection->executeStatement(
            'UPDATE aaix_stripe_datev_dispatch
             SET status = :sending, attempts = attempts + 1, started_at = :now, next_attempt_at = NULL, failure_code = NULL, failure_values = NULL
             WHERE id = :id AND status = :waiting',
            ['sending' => DispatchStatus::Sending->value, 'now' => self::store($now), 'id' => Uuid::fromHexToBytes($id), 'waiting' => DispatchStatus::Waiting->value],
        );
    }

    public function finish(string $id, DispatchStatus $status): void
    {
        $this->update($id, ['status' => $status->value, 'failure_code' => null, 'failure_values' => null]);
    }

    /**
     * @param array<string, string> $values
     */
    public function fail(string $id, string $code, array $values, ?\DateTimeImmutable $nextAttemptAt): void
    {
        $this->update($id, [
            'status' => ($nextAttemptAt === null ? DispatchStatus::Failed : DispatchStatus::Waiting)->value,
            'next_attempt_at' => $nextAttemptAt === null ? null : self::store($nextAttemptAt),
            'failure_code' => $code,
            'failure_values' => json_encode((object) $values, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function update(string $id, array $changes): void
    {
        $this->connection->update('aaix_stripe_datev_dispatch', $changes, ['id' => Uuid::fromHexToBytes($id)]);
    }

    private static function store(\DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Dispatch
    {
        $utc = new \DateTimeZone('UTC');

        return new Dispatch(
            Uuid::fromBytesToHex($row['id']),
            Uuid::fromBytesToHex($row['account_id']),
            BookingPeriod::ofDays($row['first_day'], $row['last_day']),
            json_decode($row['recipients'], true, 512, \JSON_THROW_ON_ERROR),
            $row['sent_by'],
            DispatchStatus::from($row['status']),
            (int) $row['attempts'],
            $row['next_attempt_at'] === null ? null : new \DateTimeImmutable($row['next_attempt_at'], $utc),
            $row['booking_count'] === null ? null : (int) $row['booking_count'],
            $row['failure_code'],
            $row['failure_values'] === null ? null : json_decode($row['failure_values'], true, 512, \JSON_THROW_ON_ERROR),
            new \DateTimeImmutable($row['started_at'], $utc),
        );
    }
}
