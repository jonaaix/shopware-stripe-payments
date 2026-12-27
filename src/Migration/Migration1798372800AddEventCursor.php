<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798372800AddEventCursor extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798372800;
    }

    public function update(Connection $connection): void
    {
        $this->addColumn($connection, 'aaix_stripe_account', 'events_read_until', 'DATETIME(3)');
    }
}
