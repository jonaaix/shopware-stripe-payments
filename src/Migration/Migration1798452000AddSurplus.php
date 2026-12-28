<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798452000AddSurplus extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798452000;
    }

    public function update(Connection $connection): void
    {
        $this->addColumn($connection, 'aaix_stripe_payment', 'customer_ref', 'VARCHAR(64)');
        $this->addColumn($connection, 'aaix_stripe_payment', 'amount_surplus', 'INT', false, '0');
        if (!$this->indexExists($connection, 'aaix_stripe_payment', 'idx.aaix_stripe_payment.customer_ref')) {
            $connection->executeStatement('ALTER TABLE aaix_stripe_payment ADD INDEX `idx.aaix_stripe_payment.customer_ref` (customer_ref)');
        }
    }
}
