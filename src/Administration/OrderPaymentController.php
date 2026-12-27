<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class OrderPaymentController
{
    public function __construct(
        private PaymentRepository $payments,
        private PaymentSynchronizer $synchronizer,
        private PaymentPresenter $presenter,
    ) {
    }

    #[Route(
        path: '/api/_action/aaix-stripe/order/{orderId}/payments',
        name: 'api.action.aaix-stripe.order.payments',
        requirements: ['orderId' => '[0-9a-f]{32}'],
        defaults: ['_acl' => ['order:read']],
        methods: ['GET'],
    )]
    public function list(string $orderId, Request $request): JsonResponse
    {
        $locale = self::locale($request);

        return new JsonResponse(['payments' => array_map(
            fn (Payment $payment) => $this->presenter->present($payment, $locale),
            $this->payments->forOrder($orderId),
        )]);
    }

    #[Route(
        path: '/api/_action/aaix-stripe/payment/{paymentId}/sync',
        name: 'api.action.aaix-stripe.payment.sync',
        requirements: ['paymentId' => '[0-9a-f]{32}'],
        defaults: ['_acl' => ['order:update']],
        methods: ['POST'],
    )]
    public function sync(string $paymentId, Request $request, Context $context): Response
    {
        $payment = $this->payments->find($paymentId) ?? throw new NotFoundHttpException('The payment does not exist.');

        return new JsonResponse($this->presenter->present($this->synchronizer->sync($payment, $context), self::locale($request)));
    }

    private static function locale(Request $request): string
    {
        return $request->query->getString('locale', 'en-GB');
    }
}
