<?php declare(strict_types=1);

namespace Aaix\StripePayments;

use Aaix\StripePayments\Checkout\StripePaymentHandler;
use Aaix\StripePayments\Migration\Migration1798394400AllowReopeningRefunds;
use Aaix\StripePayments\Migration\Migration1798405260CreateRules;
use Aaix\StripePayments\Migration\Migration1798475460AddDatevMailTemplate;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Uuid\Uuid;

final class AaixStripePayments extends Plugin
{
    public function deactivate(DeactivateContext $deactivateContext): void
    {
        $this->switchOffPaymentMethods();
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        $this->switchOffPaymentMethods();
        if ($uninstallContext->keepUserData()) {
            return;
        }

        $connection = $this->connection();
        $tables = [
            'aaix_stripe_subscription_payment',
            'aaix_stripe_datev_dispatch',
            'aaix_stripe_datev_schedule',
            'aaix_stripe_datev_profile',
            'aaix_stripe_payment',
            'aaix_stripe_sales_channel',
            'aaix_stripe_account',
        ];
        foreach ($tables as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS ' . $table);
        }
        Migration1798405260CreateRules::removeUnused($connection);
        Migration1798475460AddDatevMailTemplate::remove($connection);
        $connection->delete('state_machine_transition', ['id' => Uuid::fromHexToBytes(Migration1798394400AllowReopeningRefunds::TRANSITION_ID)]);
    }

    private function switchOffPaymentMethods(): void
    {
        $this->connection()->executeStatement(
            'UPDATE payment_method SET active = 0 WHERE handler_identifier = ?',
            [StripePaymentHandler::class],
        );
    }

    private function connection(): Connection
    {
        $connection = $this->container?->get(Connection::class);
        \assert($connection instanceof Connection);

        return $connection;
    }
}
