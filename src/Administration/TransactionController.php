<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Transaction\Period;
use Aaix\StripePayments\Transaction\Transaction;
use Aaix\StripePayments\Transaction\TransactionKind;
use Aaix\StripePayments\Transaction\TransactionReader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class TransactionController
{
    public function __construct(
        private AccountRepository $accounts,
        private TransactionReader $transactions,
        private TransactionPresenter $presenter,
    ) {
    }

    #[Route(
        path: '/api/_action/aaix-stripe/account/{accountId}/transactions',
        name: 'api.action.aaix-stripe.account.transactions',
        defaults: ['_acl' => [SettingsController::VIEWER]],
        methods: ['GET'],
    )]
    public function list(string $accountId, Request $request): JsonResponse
    {
        $query = $request->query;
        $locale = $query->getString('locale', 'en-GB');
        $account = $this->accounts->get($accountId);
        $page = $this->transactions->page(
            $account,
            Period::fromDays($query->getString('from'), $query->getString('to'), $query->getString('timezone', 'UTC')),
            $query->getEnum('kind', TransactionKind::class),
            $query->getString('after') ?: null,
        );

        return new JsonResponse([
            'transactions' => array_map(fn (Transaction $transaction) => $this->presenter->present($transaction, $account, $locale), $page->transactions),
            'nextCursor' => $page->nextCursor,
        ]);
    }
}
