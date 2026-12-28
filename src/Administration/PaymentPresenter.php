<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;

final readonly class PaymentPresenter
{
    public function __construct(
        private AccountRepository $accounts,
        private StripeMethodCatalog $catalog,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Payment $payment, string $localeCode): array
    {
        $account = $this->accounts->get($payment->accountId);
        $settlementCurrency = $payment->settlementCurrency ?? $payment->currency;
        $payout = self::payout($payment);

        return [
            'id' => $payment->id,
            'orderTransactionId' => $payment->orderTransactionId,
            'intentRef' => $payment->intentRef,
            'state' => self::state($payment),
            'methodType' => $payment->methodType,
            'methodName' => $this->catalog->find($payment->methodType)?->nameFor($localeCode) ?? $payment->methodType,
            'methodLabel' => $payment->methodLabel,
            'currency' => $payment->currency,
            'amount' => MinorUnits::toAmount($payment->amount, $payment->currency),
            'amountRefunded' => MinorUnits::toAmount($payment->amountRefunded, $payment->currency),
            'refundable' => MinorUnits::toAmount($payment->refundable(), $payment->currency),
            'surplus' => MinorUnits::toAmount($payment->surplus, $payment->currency),
            'settlementCurrency' => $settlementCurrency,
            'fee' => $payment->fee === null ? null : MinorUnits::toAmount($payment->fee, $settlementCurrency),
            'net' => $payout === null ? null : MinorUnits::toAmount($payout, $settlementCurrency),
            'riskLevel' => $payment->riskLevel,
            'disputeStatus' => $payment->disputeStatus,
            'failureReason' => $payment->failureReason,
            'accountName' => $account->name,
            'dashboardUrl' => $payment->intentRef === null ? null : $account->dashboardUrl('payments/' . $payment->intentRef),
            'customerUrl' => $payment->customerRef === null ? null : $account->dashboardUrl('customers/' . $payment->customerRef),
            'createdAt' => $payment->createdAt->format(\DATE_ATOM),
        ];
    }

    private static function payout(Payment $payment): ?int
    {
        if ($payment->net === null || $payment->amountRefunded === 0) {
            return $payment->net;
        }

        // Stripe converts a refund at its own rate, so its share of a payout in another currency is unknown.
        return $payment->settlementCurrency === $payment->currency ? $payment->net - $payment->amountRefunded : null;
    }

    private static function state(Payment $payment): string
    {
        return match (true) {
            $payment->hasOpenDispute() => 'disputed',
            $payment->isFullyRefunded() => 'refunded',
            $payment->hasInquiry() => 'inquiry',
            $payment->amountRefunded > 0 => 'partiallyRefunded',
            $payment->status === PaymentStatus::Succeeded => 'paid',
            $payment->status === PaymentStatus::Processing => 'processing',
            $payment->status === PaymentStatus::RequiresCapture => 'authorized',
            $payment->status === PaymentStatus::RequiresPaymentMethod => 'failed',
            $payment->status->isClosed() => 'canceled',
            default => 'pending',
        };
    }
}
