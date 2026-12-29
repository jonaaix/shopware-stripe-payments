<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\Payout\BookingPeriod;
use Aaix\StripePayments\Payout\PeriodPayouts;
use Aaix\StripePayments\Payout\OrderReference;
use Aaix\StripePayments\Payout\PayoutStatement;
use Aaix\StripePayments\Transaction\Transaction;
use Aaix\StripePayments\Transaction\TransactionKind;

final readonly class PayoutPresenter
{
    public function __construct(private TransactionPresenter $transactions)
    {
    }

    /**
     * @param array<string, OrderReference> $references by order id
     *
     * @return array<string, mixed>
     */
    public function present(PeriodPayouts $payouts, array $references, Account $account, string $localeCode): array
    {
        $present = fn (Transaction $transaction) => [
            ...$this->transactions->present($transaction, $account, $localeCode),
            'bookedOn' => BookingPeriod::dayOf($transaction->createdAt)->format('Y-m-d'),
            'invoiceNumbers' => ($references[$transaction->orderId ?? ''] ?? null)?->invoiceNumbers ?? [],
            'lacksOrder' => $transaction->lacksOrder(),
            'paymentRef' => $transaction->intentRef,
        ];
        $withoutPayout = $payouts->withoutPayout();

        return [
            'totals' => self::totals($payouts->transactions, $withoutPayout),
            'payouts' => array_map(static fn (PayoutStatement $statement) => [
                'id' => $statement->payout->ref,
                'arrivesOn' => $statement->payout->arrivalDay->format('Y-m-d'),
                'state' => $statement->state()->value,
                'withoutOrder' => $statement->countWithoutOrder(),
                'currency' => $statement->payout->currency,
                ...self::sums($statement->transactions, $statement->payout->currency),
                'net' => MinorUnits::toAmount($statement->payout->amount, $statement->payout->currency),
                'dashboardUrl' => $account->dashboardUrl('payouts/' . $statement->payout->ref),
                'transactions' => array_map($present, $statement->transactions),
            ], $payouts->statements),
            'withoutPayout' => array_map($present, $withoutPayout),
            'nextPayoutFrom' => $withoutPayout === [] ? null : BookingPeriod::dayOf(max(array_column($withoutPayout, 'availableOn')))->format('Y-m-d'),
        ];
    }

    /**
     * @param list<Transaction> $transactions
     * @param list<Transaction> $withoutPayout
     *
     * @return list<array<string, mixed>>
     */
    private static function totals(array $transactions, array $withoutPayout): array
    {
        $isPayout = static fn (Transaction $transaction) => $transaction->kind === TransactionKind::Payout;
        $payouts = array_filter($transactions, $isPayout);
        $others = array_filter($transactions, static fn (Transaction $transaction) => !$isPayout($transaction));

        return array_map(static fn (string $currency) => [
            'currency' => $currency,
            ...self::sums($others, $currency),
            'paidOut' => MinorUnits::toAmount(-self::sum($payouts, 'amount', $currency), $currency),
            'withoutPayout' => MinorUnits::toAmount(self::sum($withoutPayout, 'net', $currency), $currency),
        ], array_values(array_unique(array_column($transactions, 'currency'))));
    }

    /**
     * @param array<int, Transaction> $transactions
     *
     * @return array{gross: float, fee: float}
     */
    private static function sums(array $transactions, string $currency): array
    {
        $gross = self::sum(array_filter($transactions, static fn (Transaction $transaction) => $transaction->kind !== TransactionKind::Fee), 'amount', $currency);

        return [
            'gross' => MinorUnits::toAmount($gross, $currency),
            'fee' => MinorUnits::toAmount($gross - self::sum($transactions, 'net', $currency), $currency),
        ];
    }

    /**
     * @param array<int, Transaction> $transactions
     */
    private static function sum(array $transactions, string $field, string $currency): int
    {
        return array_sum(array_column(array_filter($transactions, static fn (Transaction $transaction) => $transaction->currency === $currency), $field));
    }
}
