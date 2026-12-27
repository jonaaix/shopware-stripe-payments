<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

use Aaix\StripePayments\Payout\BookingMonth;
use Aaix\StripePayments\Payout\MonthlyPayouts;
use Aaix\StripePayments\Payout\OrderReference;
use Aaix\StripePayments\Payout\OrderReferenceReader;
use Aaix\StripePayments\Transaction\Transaction;
use Aaix\StripePayments\Transaction\TransactionKind;

final readonly class BookingFactory
{
    // The file goes to a German tax advisor, whatever language the shop uses.
    private const LABELS = [
        TransactionKind::Payment->value => null,
        TransactionKind::Refund->value => 'Erstattung',
        TransactionKind::Reversal->value => 'Rückbuchung',
        TransactionKind::Payout->value => 'Stripe-Auszahlung',
        TransactionKind::Fee->value => 'Stripe-Gebühr',
        TransactionKind::Other->value => 'Stripe-Vorgang',
    ];
    private const CURRENCY = 'EUR';
    private const TEXT_LENGTH = 60;

    public function __construct(private OrderReferenceReader $references)
    {
    }

    /**
     * @return list<Booking> oldest first
     */
    public function create(MonthlyPayouts $payouts, DatevProfile $profile): array
    {
        $references = $this->references->forPayouts($payouts);
        $bookings = [];
        foreach (array_reverse($payouts->transactions) as $transaction) {
            if ($transaction->currency === self::CURRENCY) {
                $bookings = [...$bookings, ...$this->bookings($transaction, $payouts, $references[$transaction->orderId ?? ''] ?? null, $profile)];
            }
        }

        return $bookings;
    }

    /**
     * @return list<Booking>
     */
    private function bookings(Transaction $transaction, MonthlyPayouts $payouts, ?OrderReference $reference, DatevProfile $profile): array
    {
        $payout = $payouts->payoutOf($transaction);
        $payoutDay = $payout?->arrivalDay->format('d.m.Y');
        $payoutRef = $transaction->payoutRef ?? $payout?->ref;
        $invoiceNumber = $reference?->invoiceNumbers[0] ?? null;
        $openItemNumbers = [$invoiceNumber, $transaction->orderNumber];
        if ($profile->openItemNumber === OpenItemNumber::Order) {
            $openItemNumbers = array_reverse($openItemNumbers);
        }
        $numbers = implode(' / ', array_filter([$transaction->orderNumber, $invoiceNumber]));
        $subject = $transaction->lacksOrder() ? 'Ohne Bestellung' : $numbers;

        $booking = fn (int $amount, int $contraAccount, ?string $label) => new Booking(
            $amount,
            $profile->balanceAccount,
            $contraAccount,
            BookingMonth::dayOf($transaction->createdAt),
            $openItemNumbers[0] ?? $openItemNumbers[1] ?? '',
            $transaction->kind === TransactionKind::Payout
                ? implode(' ', array_filter([$label, $payoutDay]))
                : self::text($subject, $label, $payoutDay === null ? 'ohne Auszahlung' : 'Auszahlung ' . $payoutDay),
            (string) $transaction->orderNumber,
            (string) $payoutRef,
            array_filter([
                'Bestellnummer' => $transaction->orderNumber,
                'Rechnungsnummer' => implode(', ', $reference?->invoiceNumbers ?? []),
                'Stripe-Auszahlung' => $payoutRef,
                'Auszahlungsdatum' => $payoutDay,
                'Stripe-Vorgang' => $transaction->intentRef ?? $transaction->ref,
                'Beschreibung' => $transaction->orderNumber === null ? $transaction->description : null,
            ]),
        );

        return array_values(array_filter([
            $transaction->amount === 0 ? null : $booking($transaction->amount, self::contraAccount($transaction, $reference, $profile), self::LABELS[$transaction->kind->value]),
            $transaction->fee === 0 ? null : $booking(-$transaction->fee, $profile->feeAccount, self::LABELS[TransactionKind::Fee->value]),
        ]));
    }

    private static function contraAccount(Transaction $transaction, ?OrderReference $reference, DatevProfile $profile): int
    {
        return match (true) {
            $transaction->kind === TransactionKind::Payout => $profile->payoutAccount,
            $transaction->kind === TransactionKind::Fee => $profile->feeAccount,
            $transaction->kind === TransactionKind::Other, $transaction->lacksOrder() => $profile->otherAccount,
            default => $profile->customerAccountFor($reference?->customerNumber),
        };
    }

    private static function text(string $subject, ?string $label, string $payout): string
    {
        $end = implode(', ', array_filter([$label, $payout]));
        $start = mb_substr($subject, 0, self::TEXT_LENGTH - mb_strlen($end) - 2);

        return $start === '' ? $end : $start . ', ' . $end;
    }
}
