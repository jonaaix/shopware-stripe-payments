<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798408800CreateSubscriptionPayments extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798408800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS aaix_stripe_subscription_payment (
                subscription_id BINARY(16) NOT NULL,
                payment_id BINARY(16) NOT NULL,
                PRIMARY KEY (subscription_id, payment_id),
                CONSTRAINT `fk.aaix_stripe_subscription_payment.payment_id` FOREIGN KEY (payment_id)
                    REFERENCES aaix_stripe_payment (id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci
            SQL);
    }
}
