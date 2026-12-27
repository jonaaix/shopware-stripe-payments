<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Datev\CustomerAccountSource;
use Aaix\StripePayments\Datev\DatevException;
use Aaix\StripePayments\Datev\DatevProfile;
use Aaix\StripePayments\Datev\DatevProfileRepository;
use Aaix\StripePayments\Datev\OpenItemNumber;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/_action/aaix-stripe/account/{accountId}/datev-profile', defaults: ['_routeScope' => ['api']])]
final readonly class DatevProfileController
{
    public function __construct(private AccountRepository $accounts, private DatevProfileRepository $profiles)
    {
    }

    #[Route(name: 'api.action.aaix-stripe.account.datev-profile', defaults: ['_acl' => [SettingsController::VIEWER]], methods: ['GET'])]
    public function show(string $accountId): JsonResponse
    {
        return new JsonResponse(['profile' => $this->profiles->find($this->accounts->get($accountId)->id)]);
    }

    #[Route(name: 'api.action.aaix-stripe.account.datev-profile.save', defaults: ['_acl' => [SettingsController::EDITOR]], methods: ['PUT'])]
    public function save(string $accountId, Request $request): Response
    {
        $number = static fn (string $field) => (int) (filter_var($request->request->getString($field), \FILTER_VALIDATE_INT) ?: throw DatevException::invalidProfile($field));
        $this->profiles->save($this->accounts->get($accountId)->id, new DatevProfile(
            $number('consultantNumber'),
            $number('clientNumber'),
            $number('fiscalYearStartMonth'),
            $number('accountNumberLength'),
            $request->request->getString('chartOfAccounts'),
            OpenItemNumber::tryFrom($request->request->getString('openItemNumber')) ?? throw DatevException::invalidProfile('openItemNumber'),
            CustomerAccountSource::tryFrom($request->request->getString('customerAccountSource')) ?? throw DatevException::invalidProfile('customerAccountSource'),
            $number('customerAccount'),
            $number('balanceAccount'),
            $number('feeAccount'),
            $number('payoutAccount'),
            $number('otherAccount'),
        ));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
