<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

final readonly class DatevProfile
{
    private const RANGES = [
        'consultantNumber' => [1001, 9_999_999],
        'clientNumber' => [1, 99_999],
        'fiscalYearStartMonth' => [1, 12],
        'accountNumberLength' => [4, 8],
    ];
    private const CHARTS_OF_ACCOUNTS = ['', '03', '04'];
    private const LEDGER_ACCOUNTS = ['balanceAccount', 'feeAccount', 'payoutAccount', 'otherAccount'];

    public function __construct(
        public int $consultantNumber,
        public int $clientNumber,
        public int $fiscalYearStartMonth,
        public int $accountNumberLength,
        public string $chartOfAccounts,
        public OpenItemNumber $openItemNumber,
        public CustomerAccountSource $customerAccountSource,
        public int $customerAccount,
        public int $balanceAccount,
        public int $feeAccount,
        public int $payoutAccount,
        public int $otherAccount,
    ) {
        foreach (self::RANGES as $field => [$min, $max]) {
            if ($this->$field < $min || $this->$field > $max) {
                throw DatevException::invalidProfile($field);
            }
        }
        if (!\in_array($chartOfAccounts, self::CHARTS_OF_ACCOUNTS, true)) {
            throw DatevException::invalidProfile('chartOfAccounts');
        }
        foreach (self::LEDGER_ACCOUNTS as $field) {
            if ($this->$field < 1 || $this->$field >= 10 ** $accountNumberLength) {
                throw DatevException::invalidProfile($field);
            }
        }
        // Customer accounts are one digit longer than general ledger accounts.
        if ($customerAccount < 1 || $customerAccount >= 10 ** ($accountNumberLength + 1)) {
            throw DatevException::invalidProfile('customerAccount');
        }
    }

    public function customerAccountFor(?string $customerNumber): int
    {
        // DATEV reserves the personal accounts that start with 1 to 6 for customers.
        $isCustomerAccount = preg_match('/^[1-6]\d{' . $this->accountNumberLength . '}$/', (string) $customerNumber) === 1;

        return $this->customerAccountSource === CustomerAccountSource::CustomerNumber && $isCustomerAccount ? (int) $customerNumber : $this->customerAccount;
    }

    public function fiscalYearStart(\DateTimeImmutable $day): \DateTimeImmutable
    {
        $start = $day->setDate((int) $day->format('Y'), $this->fiscalYearStartMonth, 1);

        return $start <= $day ? $start : $start->modify('-1 year');
    }
}
