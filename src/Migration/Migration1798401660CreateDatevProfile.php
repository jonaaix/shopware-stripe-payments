<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798401660CreateDatevProfile extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798401660;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_datev_profile (
                account_id BINARY(16) NOT NULL,
                consultant_number INT UNSIGNED NOT NULL,
                client_number INT UNSIGNED NOT NULL,
                fiscal_year_start_month TINYINT UNSIGNED NOT NULL,
                account_number_length TINYINT UNSIGNED NOT NULL,
                chart_of_accounts VARCHAR(2) NOT NULL,
                open_item_number VARCHAR(32) NOT NULL,
                customer_account_source VARCHAR(32) NOT NULL,
                customer_account INT UNSIGNED NOT NULL,
                balance_account INT UNSIGNED NOT NULL,
                fee_account INT UNSIGNED NOT NULL,
                payout_account INT UNSIGNED NOT NULL,
                other_account INT UNSIGNED NOT NULL,
                created_at DATETIME(3) NOT NULL,
                updated_at DATETIME(3) NULL,
                PRIMARY KEY (account_id),
                CONSTRAINT `fk.aaix_stripe_datev_profile.account_id` FOREIGN KEY (account_id)
                    REFERENCES aaix_stripe_account (id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);
    }
}
