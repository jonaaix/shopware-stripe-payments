<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class DatevProfileRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $accountId): ?DatevProfile
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM aaix_stripe_datev_profile WHERE account_id = ?', [Uuid::fromHexToBytes($accountId)]);

        return $row === false ? null : new DatevProfile(
            (int) $row['consultant_number'],
            (int) $row['client_number'],
            (int) $row['fiscal_year_start_month'],
            (int) $row['account_number_length'],
            $row['chart_of_accounts'],
            OpenItemNumber::from($row['open_item_number']),
            CustomerAccountSource::from($row['customer_account_source']),
            (int) $row['customer_account'],
            (int) $row['balance_account'],
            (int) $row['fee_account'],
            (int) $row['payout_account'],
            (int) $row['other_account'],
        );
    }

    public function get(string $accountId): DatevProfile
    {
        return $this->find($accountId) ?? throw DatevException::missingProfile();
    }

    public function save(string $accountId, DatevProfile $profile): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $data = [
            'consultant_number' => $profile->consultantNumber,
            'client_number' => $profile->clientNumber,
            'fiscal_year_start_month' => $profile->fiscalYearStartMonth,
            'account_number_length' => $profile->accountNumberLength,
            'chart_of_accounts' => $profile->chartOfAccounts,
            'open_item_number' => $profile->openItemNumber->value,
            'customer_account_source' => $profile->customerAccountSource->value,
            'customer_account' => $profile->customerAccount,
            'balance_account' => $profile->balanceAccount,
            'fee_account' => $profile->feeAccount,
            'payout_account' => $profile->payoutAccount,
            'other_account' => $profile->otherAccount,
        ];
        $id = ['account_id' => Uuid::fromHexToBytes($accountId)];

        $this->find($accountId) === null
            ? $this->connection->insert('aaix_stripe_datev_profile', [...$id, ...$data, 'created_at' => $now])
            : $this->connection->update('aaix_stripe_datev_profile', [...$data, 'updated_at' => $now], $id);
    }
}
