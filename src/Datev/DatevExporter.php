<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Payout\BookingPeriod;
use Aaix\StripePayments\Payout\PayoutReader;

final readonly class DatevExporter
{
    public function __construct(private PayoutReader $payouts, private DatevProfileRepository $profiles, private BookingFactory $bookings)
    {
    }

    public function export(Account $account, BookingPeriod $period): DatevExport
    {
        $profile = $this->profiles->get($account->id);
        $bookings = $this->bookings->create($this->payouts->read($account, $period), $profile);
        $now = BookingPeriod::dayOf(new \DateTimeImmutable());

        $files = [];
        // Tax advisors book month by month, so each calendar month gets a file of its own.
        foreach ($period->byMonth() as $month) {
            $booked = array_values(array_filter($bookings, static fn (Booking $booking) => $month->contains($booking->day)));
            if ($booked !== []) {
                $files[] = [
                    'name' => 'EXTF_Stripe_' . str_replace(' - ', '_', $month->label()) . '.csv',
                    'content' => base64_encode(BookingBatchFile::render($booked, $profile, $month, $now)),
                ];
            }
        }

        return new DatevExport($files, \count($bookings));
    }
}
