<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798475400CreateDatevDispatch extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798475400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_datev_schedule (
                account_id BINARY(16) NOT NULL,
                is_active TINYINT(1) NOT NULL,
                recipients JSON NOT NULL,
                send_interval VARCHAR(16) NOT NULL,
                delay_days TINYINT UNSIGNED NOT NULL,
                send_time CHAR(5) NOT NULL,
                next_day DATE NOT NULL,
                created_at DATETIME(3) NOT NULL,
                updated_at DATETIME(3) NULL,
                PRIMARY KEY (account_id),
                CONSTRAINT `fk.aaix_stripe_datev_schedule.account_id` FOREIGN KEY (account_id)
                    REFERENCES aaix_stripe_account (id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_datev_dispatch (
                id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                first_day DATE NOT NULL,
                last_day DATE NOT NULL,
                recipients JSON NOT NULL,
                sent_by VARCHAR(255) NULL,
                status VARCHAR(16) NOT NULL,
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                next_attempt_at DATETIME(3) NULL,
                files LONGTEXT NULL,
                booking_count INT UNSIGNED NULL,
                failure_code VARCHAR(64) NULL,
                failure_values JSON NULL,
                started_at DATETIME(3) NOT NULL,
                created_at DATETIME(3) NOT NULL,
                PRIMARY KEY (id),
                KEY `idx.aaix_stripe_datev_dispatch.account_id` (account_id, created_at),
                KEY `idx.aaix_stripe_datev_dispatch.status` (status, next_attempt_at),
                CONSTRAINT `fk.aaix_stripe_datev_dispatch.account_id` FOREIGN KEY (account_id)
                    REFERENCES aaix_stripe_account (id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);
    }
}
