<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798329600CreateStripeTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798329600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_account (
                id BINARY(16) NOT NULL,
                name VARCHAR(255) NOT NULL,
                account_ref VARCHAR(255) NULL,
                livemode TINYINT(1) NOT NULL,
                publishable_key VARCHAR(255) NOT NULL,
                secret_key TEXT NOT NULL,
                secret_key_hint CHAR(4) NOT NULL,
                webhook_ref VARCHAR(255) NULL,
                webhook_secret TEXT NULL,
                available_methods JSON NOT NULL,
                synced_at DATETIME(3) NULL,
                created_at DATETIME(3) NOT NULL,
                updated_at DATETIME(3) NULL,
                PRIMARY KEY (id)
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_sales_channel (
                sales_channel_id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                PRIMARY KEY (sales_channel_id),
                CONSTRAINT `fk.aaix_stripe_sales_channel.sales_channel_id` FOREIGN KEY (sales_channel_id)
                    REFERENCES sales_channel (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.aaix_stripe_sales_channel.account_id` FOREIGN KEY (account_id)
                    REFERENCES aaix_stripe_account (id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_payment (
                id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                order_id BINARY(16) NOT NULL,
                order_transaction_id BINARY(16) NOT NULL,
                order_transaction_version_id BINARY(16) NOT NULL,
                payment_intent_ref VARCHAR(255) NULL,
                method_type VARCHAR(64) NOT NULL,
                method_label VARCHAR(255) NULL,
                status VARCHAR(64) NOT NULL,
                currency CHAR(3) NOT NULL,
                amount BIGINT NOT NULL,
                amount_received BIGINT NOT NULL DEFAULT 0,
                amount_refunded BIGINT NOT NULL DEFAULT 0,
                fee BIGINT NULL,
                net BIGINT NULL,
                settlement_currency CHAR(3) NULL,
                risk_level VARCHAR(32) NULL,
                dispute_status VARCHAR(64) NULL,
                failure_reason VARCHAR(255) NULL,
                next_step JSON NULL,
                synced_at DATETIME(3) NULL,
                created_at DATETIME(3) NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY `uniq.aaix_stripe_payment.payment_intent_ref` (payment_intent_ref),
                KEY `idx.aaix_stripe_payment.order_id` (order_id),
                KEY `idx.aaix_stripe_payment.status` (status, synced_at),
                CONSTRAINT `fk.aaix_stripe_payment.account_id` FOREIGN KEY (account_id)
                    REFERENCES aaix_stripe_account (id) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk.aaix_stripe_payment.order_transaction_id` FOREIGN KEY (order_transaction_id, order_transaction_version_id)
                    REFERENCES order_transaction (id, version_id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);
    }
}
