<?php declare(strict_types=1);

namespace Aaix\StripePayments\Webhook;

use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Account\SecretCipher;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class WebhookController
{
    public function __construct(
        private AccountRepository $accounts,
        private SecretCipher $cipher,
        private SignatureVerifier $signatures,
        private EventPaymentResolver $resolver,
        private PaymentSynchronizer $synchronizer,
    ) {
    }

    #[Route(path: '/api/aaix-stripe/webhook/{accountId}', name: 'api.aaix-stripe.webhook', defaults: ['auth_required' => false], methods: ['POST'])]
    public function receive(string $accountId, Request $request, Context $context): Response
    {
        $account = $this->accounts->find($accountId);
        if ($account?->encryptedWebhookSecret === null) {
            return new Response(status: Response::HTTP_NOT_FOUND);
        }

        try {
            $this->signatures->verify(
                $request->getContent(),
                (string) $request->headers->get('Stripe-Signature'),
                $this->cipher->decrypt($account->encryptedWebhookSecret),
                new \DateTimeImmutable(),
            );
        } catch (InvalidSignatureException) {
            return new Response(status: Response::HTTP_BAD_REQUEST);
        }

        $payment = $this->resolver->resolve($account, json_decode($request->getContent(), true) ?? []);
        if ($payment !== null) {
            $this->synchronizer->sync($payment, $context);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
