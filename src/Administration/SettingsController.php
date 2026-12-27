<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\AccountConnector;
use Aaix\StripePayments\Account\AccountException;
use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\ApiKeyPair;
use Aaix\StripePayments\Account\PaymentDomainRegistrar;
use Aaix\StripePayments\PaymentMethod\PaymentMethodInstaller;
use Aaix\StripePayments\PaymentMethod\StripeMethod;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class SettingsController
{
    private const VIEWER = 'aaix_stripe.viewer';
    private const EDITOR = 'aaix_stripe.editor';

    public function __construct(
        private AccountRepository $accounts,
        private AccountConnector $connector,
        private PaymentDomainRegistrar $domains,
        private PaymentMethodInstaller $paymentMethods,
        private StripeMethodCatalog $catalog,
    ) {
    }

    #[Route(path: '/api/_action/aaix-stripe/settings', name: 'api.action.aaix-stripe.settings', defaults: ['_acl' => [self::VIEWER]], methods: ['GET'])]
    public function overview(Request $request, Context $context): JsonResponse
    {
        $enabled = $this->paymentMethods->enabledTypes($context);
        $locale = $request->query->getString('locale', 'en-GB');

        return new JsonResponse([
            'accounts' => array_map(self::present(...), $this->accounts->all()),
            'assignments' => (object) $this->accounts->assignments(),
            'methods' => array_values(array_map(static fn (StripeMethod $method) => [
                'type' => $method->type,
                'name' => $method->nameFor($locale),
                'currencies' => $method->currencies,
                'countries' => $method->countries,
                'enabled' => \in_array($method->type, $enabled, true),
            ], $this->catalog->all())),
        ]);
    }

    #[Route(path: '/api/_action/aaix-stripe/account', name: 'api.action.aaix-stripe.account.connect', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function connect(Request $request): JsonResponse
    {
        return new JsonResponse(self::present($this->connector->connect(self::name($request), self::keys($request))), Response::HTTP_CREATED);
    }

    #[Route(path: '/api/_action/aaix-stripe/account/{accountId}', name: 'api.action.aaix-stripe.account.update', defaults: ['_acl' => [self::EDITOR]], methods: ['PATCH'])]
    public function update(string $accountId, Request $request): JsonResponse
    {
        $account = $this->accounts->get($accountId)->with(['name' => self::name($request)]);
        if ($request->request->getString('secretKey') !== '') {
            return new JsonResponse(self::present($this->connector->replaceKeys($account, self::keys($request))));
        }
        $this->accounts->save($account);

        return new JsonResponse(self::present($account));
    }

    #[Route(path: '/api/_action/aaix-stripe/account/{accountId}/refresh', name: 'api.action.aaix-stripe.account.refresh', defaults: ['_acl' => [self::EDITOR]], methods: ['POST'])]
    public function refresh(string $accountId): JsonResponse
    {
        $account = $this->connector->refresh($this->accounts->get($accountId));
        $this->domains->register($account);

        return new JsonResponse(self::present($account));
    }

    #[Route(path: '/api/_action/aaix-stripe/account/{accountId}', name: 'api.action.aaix-stripe.account.delete', defaults: ['_acl' => [self::EDITOR]], methods: ['DELETE'])]
    public function disconnect(string $accountId): Response
    {
        $this->connector->disconnect($this->accounts->get($accountId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/sales-channel/{salesChannelId}',
        name: 'api.action.aaix-stripe.sales-channel',
        requirements: ['salesChannelId' => '[0-9a-f]{32}'],
        defaults: ['_acl' => [self::EDITOR]],
        methods: ['PUT'],
    )]
    public function assign(string $salesChannelId, Request $request, Context $context): Response
    {
        $accountId = $request->request->getString('accountId');
        $account = $accountId === '' ? null : $this->accounts->get($accountId);
        $isNew = !isset($this->accounts->assignments()[$salesChannelId]);
        $this->accounts->assign($salesChannelId, $account?->id);
        if ($account !== null) {
            if ($isNew) {
                $this->paymentMethods->offerIn($salesChannelId, $context);
            }
            $this->domains->register($account);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route(path: '/api/_action/aaix-stripe/method/{type}', name: 'api.action.aaix-stripe.method', defaults: ['_acl' => [self::EDITOR]], methods: ['PUT'])]
    public function toggle(string $type, Request $request, Context $context): Response
    {
        $method = $this->catalog->find($type) ?? throw new NotFoundHttpException('The payment method does not exist.');
        $isEnabled = $request->request->getBoolean('enabled');
        $isEnabled ? $this->paymentMethods->enable($method, $context) : $this->paymentMethods->disable($method, $context);
        if ($isEnabled && $method->needsRegisteredDomain()) {
            array_map($this->domains->register(...), $this->accounts->all());
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private static function name(Request $request): string
    {
        $name = trim($request->request->getString('name'));

        return $name !== '' && mb_strlen($name) <= 255 ? $name : throw new BadRequestHttpException('A name with at most 255 characters is required.');
    }

    /**
     * @throws AccountException
     */
    private static function keys(Request $request): ApiKeyPair
    {
        return new ApiKeyPair(trim($request->request->getString('publishableKey')), trim($request->request->getString('secretKey')));
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Account $account): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'accountRef' => $account->accountRef,
            'livemode' => $account->livemode,
            'publishableKey' => $account->publishableKey,
            'secretKeyHint' => $account->secretKeyHint,
            'hasWebhook' => $account->hasWebhook(),
            'availableMethods' => $account->availableMethods,
        ];
    }
}
