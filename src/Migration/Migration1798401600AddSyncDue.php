<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798401600AddSyncDue extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798401600;
    }

    public function update(Connection $connection): void
    {
        $this->addColumn($connection, 'aaix_stripe_payment', 'sync_due', 'TINYINT(1)', false, '0');
    }
}
