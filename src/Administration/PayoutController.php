<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Datev\BookingBatchFile;
use Aaix\StripePayments\Datev\BookingFactory;
use Aaix\StripePayments\Datev\DatevException;
use Aaix\StripePayments\Datev\DatevProfileRepository;
use Aaix\StripePayments\Payout\BookingMonth;
use Aaix\StripePayments\Payout\OrderReferenceReader;
use Aaix\StripePayments\Payout\PayoutReader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class PayoutController
{
    public function __construct(
        private AccountRepository $accounts,
        private PayoutReader $payouts,
        private OrderReferenceReader $references,
        private PayoutPresenter $presenter,
        private DatevProfileRepository $profiles,
        private BookingFactory $bookings,
    ) {
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/payouts/{month}',
        name: 'api.action.aaix-stripe.account.payouts',
        defaults: ['_acl' => [SettingsController::VIEWER]],
        methods: ['GET'],
    )]
    public function month(string $accountId, string $month, Request $request): JsonResponse
    {
        $account = $this->accounts->get($accountId);
        $payouts = $this->payouts->month($account, BookingMonth::fromString($month));

        return new JsonResponse([
            ...$this->presenter->present($payouts, $this->references->forPayouts($payouts), $account, $request->query->getString('locale', 'en-GB')),
            'hasDatevProfile' => $this->profiles->find($account->id) !== null,
        ]);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/payouts/{month}/datev',
        name: 'api.action.aaix-stripe.account.payouts.datev',
        defaults: ['_acl' => [SettingsController::VIEWER]],
        methods: ['GET'],
    )]
    public function datev(string $accountId, string $month): JsonResponse
    {
        $account = $this->accounts->get($accountId);
        $profile = $this->profiles->get($account->id);
        $bookingMonth = BookingMonth::fromString($month);
        $bookings = $this->bookings->create($this->payouts->month($account, $bookingMonth), $profile);
        if ($bookings === []) {
            throw DatevException::nothingToExport();
        }

        return new JsonResponse([
            'fileName' => 'EXTF_Stripe_' . $bookingMonth->value . '.csv',
            'content' => base64_encode(BookingBatchFile::render($bookings, $profile, $bookingMonth, BookingMonth::dayOf(new \DateTimeImmutable()))),
        ]);
    }
}
