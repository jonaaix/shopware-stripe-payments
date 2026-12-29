<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev\Dispatch;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class DispatchScheduleRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $accountId): ?DispatchSchedule
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM aaix_stripe_datev_schedule WHERE account_id = ?', [Uuid::fromHexToBytes($accountId)]);

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @return array<string, DispatchSchedule> by account id
     */
    public function active(): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociativeIndexed(
            'SELECT LOWER(HEX(account_id)) AS id, schedule.* FROM aaix_stripe_datev_schedule schedule WHERE is_active = 1',
        ));
    }

    public function save(string $accountId, DispatchSchedule $schedule): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $data = [
            'is_active' => (int) $schedule->isActive,
            'recipients' => json_encode($schedule->recipients, \JSON_THROW_ON_ERROR),
            'send_interval' => $schedule->interval->value,
            'delay_days' => $schedule->delayDays,
            'send_time' => $schedule->sendTime,
            'next_day' => $schedule->nextDay,
        ];
        $id = ['account_id' => Uuid::fromHexToBytes($accountId)];

        $this->find($accountId) === null
            ? $this->connection->insert('aaix_stripe_datev_schedule', [...$id, ...$data, 'created_at' => $now])
            : $this->connection->update('aaix_stripe_datev_schedule', [...$data, 'updated_at' => $now], $id);
    }

    /**
     * @return bool false when the period was taken or the schedule was changed meanwhile
     */
    public function advance(string $accountId, DispatchSchedule $schedule): bool
    {
        return (bool) $this->connection->executeStatement(
            'UPDATE aaix_stripe_datev_schedule SET next_day = :after
             WHERE account_id = :account AND next_day = :before AND send_interval = :interval AND is_active = 1',
            [
                'after' => $schedule->afterNextPeriod()->nextDay,
                'account' => Uuid::fromHexToBytes($accountId),
                'before' => $schedule->nextDay,
                'interval' => $schedule->interval->value,
            ],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): DispatchSchedule
    {
        return new DispatchSchedule(
            (bool) $row['is_active'],
            json_decode($row['recipients'], true, 512, \JSON_THROW_ON_ERROR),
            DispatchInterval::from($row['send_interval']),
            (int) $row['delay_days'],
            $row['send_time'],
            $row['next_day'],
        );
    }
}
