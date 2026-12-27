<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\AccountRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class AccountNameController
{
    public function __construct(private AccountRepository $accounts)
    {
    }

    #[Route(path: '/api/_action/aaix-stripe/account-names', name: 'api.action.aaix-stripe.account-names', defaults: ['_acl' => ['rule:read']], methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(array_map(static fn (Account $account) => ['id' => $account->id, 'name' => $account->name], $this->accounts->all()));
    }
}
