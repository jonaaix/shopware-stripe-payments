<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;
use Aaix\StripePayments\Transaction\Transaction;

final readonly class TransactionPresenter
{
    public function __construct(private StripeMethodCatalog $catalog)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Transaction $transaction, Account $account, string $localeCode): array
    {
        return [
            'id' => $transaction->ref,
            'kind' => $transaction->kind->value,
            'createdAt' => $transaction->createdAt->format(\DATE_ATOM),
            'orderId' => $transaction->orderId,
            'orderNumber' => $transaction->orderNumber,
            'description' => $transaction->description,
            'methodName' => $transaction->methodType === null ? null : $this->catalog->find($transaction->methodType)?->nameFor($localeCode) ?? $transaction->methodType,
            'methodLabel' => $transaction->methodLabel,
            'currency' => $transaction->currency,
            'amount' => MinorUnits::toAmount($transaction->amount, $transaction->currency),
            'fee' => MinorUnits::toAmount($transaction->fee, $transaction->currency),
            'net' => MinorUnits::toAmount($transaction->net, $transaction->currency),
            'dashboardUrl' => match (true) {
                $transaction->payoutRef !== null => $account->dashboardUrl('payouts/' . $transaction->payoutRef),
                $transaction->intentRef !== null => $account->dashboardUrl('payments/' . $transaction->intentRef),
                default => null,
            },
        ];
    }
}
