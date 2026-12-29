<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Datev\DatevException;
use Aaix\StripePayments\Datev\DatevExporter;
use Aaix\StripePayments\Datev\DatevProfileRepository;
use Aaix\StripePayments\Payout\BookingPeriod;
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
        private DatevExporter $exporter,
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
        $payouts = $this->payouts->read($account, BookingPeriod::ofMonth($month));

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
        $export = $this->exporter->export($account, BookingPeriod::ofMonth($month));
        if ($export->files === []) {
            throw DatevException::nothingToExport();
        }
        ['name' => $name, 'content' => $content] = $export->files[0];

        return new JsonResponse(['fileName' => $name, 'content' => $content]);
    }
}
