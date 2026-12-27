<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1798405200AddPaymentSource extends MigrationStep
{
    private const COLUMNS = [
        'card_brand' => 'VARCHAR(64)',
        'card_funding' => 'VARCHAR(32)',
        'source_country' => 'CHAR(2)',
        'wallet' => 'VARCHAR(64)',
    ];

    public function getCreationTimestamp(): int
    {
        return 1798405200;
    }

    public function update(Connection $connection): void
    {
        foreach (self::COLUMNS as $column => $type) {
            $this->addColumn($connection, 'aaix_stripe_payment', $column, $type);
        }
        $this->addColumn($connection, 'aaix_stripe_payment', 'is_authenticated', 'TINYINT(1)', false, '0');
    }
}
