<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

final class Migration1798394400AllowReopeningRefunds extends MigrationStep
{
    public const TRANSITION_ID = 'aa1c57a1be0f4e0c9d5b6f2e3c4d7a10';

    public function getCreationTimestamp(): int
    {
        return 1798394400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            INSERT INTO state_machine_transition (id, action_name, state_machine_id, from_state_id, to_state_id, created_at)
            SELECT :id, 'reopen', machine.id, refunded.id, open.id, NOW(3)
            FROM state_machine machine
            INNER JOIN state_machine_state refunded ON refunded.state_machine_id = machine.id AND refunded.technical_name = 'refunded'
            INNER JOIN state_machine_state open ON open.state_machine_id = machine.id AND open.technical_name = 'open'
            WHERE machine.technical_name = 'order_transaction.state'
              AND NOT EXISTS (
                  SELECT 1 FROM state_machine_transition existing
                  WHERE existing.from_state_id = refunded.id AND existing.to_state_id = open.id
              )
            SQL, ['id' => Uuid::fromHexToBytes(self::TRANSITION_ID)]);
    }
}
