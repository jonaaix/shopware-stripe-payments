<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Payment\PaymentRepository;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

final class StripeFactsReader implements ResetInterface
{
    /**
     * @var array<string, CustomerHistory>
     */
    private array $histories = [];

    /**
     * @var array<string, Account|null>
     */
    private array $accountsBySalesChannel = [];

    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly AccountRepository $accounts,
        private readonly Connection $connection,
    ) {
    }

    public function forCheckout(string $salesChannelId, ?string $customerId): StripeFacts
    {
        $this->accountsBySalesChannel[$salesChannelId] ??= $this->accounts->forSalesChannel($salesChannelId);
        $history = $this->historyOf($customerId);

        return new StripeFacts($this->accountsBySalesChannel[$salesChannelId], history: $history, earlierHistory: $history);
    }

    public function forOrder(string $orderId, ?string $customerId): StripeFacts
    {
        $payment = $this->payments->leadingForOrder($orderId);
        $history = $this->historyOf($customerId);

        return new StripeFacts(
            $payment === null ? null : $this->accounts->find($payment->accountId),
            $payment,
            $payment?->source->country === null ? [] : $this->countryIds($payment->source->country),
            $this->billingCountry($orderId),
            $history,
            $history->withoutOrder($orderId),
        );
    }

    public function reset(): void
    {
        $this->histories = [];
        $this->accountsBySalesChannel = [];
    }

    private function historyOf(?string $customerId): CustomerHistory
    {
        return $customerId === null
            ? new CustomerHistory()
            : $this->histories[$customerId] ??= new CustomerHistory($this->payments->forCustomer($customerId));
    }

    /**
     * @return list<string>
     */
    private function countryIds(string $iso): array
    {
        return $this->connection->fetchFirstColumn('SELECT LOWER(HEX(id)) FROM country WHERE iso = ?', [$iso]);
    }

    private function billingCountry(string $orderId): ?string
    {
        return $this->connection->fetchOne(
            'SELECT country.iso FROM `order`
             INNER JOIN order_address address ON address.id = `order`.billing_address_id AND address.version_id = `order`.version_id
             INNER JOIN country ON country.id = address.country_id
             WHERE `order`.id = ? AND `order`.version_id = ?',
            [Uuid::fromHexToBytes($orderId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ) ?: null;
    }
}
