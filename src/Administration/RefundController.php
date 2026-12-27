<?php declare(strict_types=1);

namespace Aaix\StripePayments\Administration;

use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Refund\Refund;
use Aaix\StripePayments\Refund\RefundException;
use Aaix\StripePayments\Refund\RefundReader;
use Aaix\StripePayments\Refund\RefundReason;
use Aaix\StripePayments\Refund\RefundService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    path: '/api/_action/aaix-stripe/payment/{paymentId}/refunds',
    requirements: ['paymentId' => '[0-9a-f]{32}'],
    defaults: ['_routeScope' => ['api']],
)]
final readonly class RefundController
{
    public const CREATE = 'aaix_stripe_refund:create';

    public function __construct(
        private PaymentRepository $payments,
        private RefundReader $refunds,
        private RefundService $service,
    ) {
    }

    #[Route(name: 'api.action.aaix-stripe.payment.refunds', defaults: ['_acl' => ['order:read']], methods: ['GET'])]
    public function list(string $paymentId): JsonResponse
    {
        try {
            return new JsonResponse(['refunds' => array_map(self::present(...), $this->refunds->forPayment($this->payment($paymentId)))]);
        } catch (StripeException $e) {
            throw RefundException::unreadable($e->getMessage());
        }
    }

    #[Route(name: 'api.action.aaix-stripe.payment.refund', defaults: ['_acl' => [self::CREATE]], methods: ['POST'])]
    public function create(string $paymentId, Request $request, Context $context): Response
    {
        $payment = $this->payment($paymentId);
        $amount = $request->request->get('amount');
        $knownRefunded = $request->request->get('knownRefunded');
        $requestRef = $request->request->getString('requestRef');
        if (!is_numeric($amount) || !is_numeric($knownRefunded) || !Uuid::isValid($requestRef)) {
            throw new BadRequestHttpException('An amount, the known refunded amount and a request reference are required.');
        }

        $this->service->refund(
            $payment,
            MinorUnits::fromAmount((float) $amount, $payment->currency),
            MinorUnits::fromAmount((float) $knownRefunded, $payment->currency),
            RefundReason::tryFrom($request->request->getString('reason')) ?? throw new BadRequestHttpException('The reason is not supported.'),
            $requestRef,
            $context,
        );

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private function payment(string $id): Payment
    {
        return $this->payments->find($id) ?? throw new NotFoundHttpException('The payment does not exist.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Refund $refund): array
    {
        return [
            'ref' => $refund->ref,
            'status' => $refund->status->value,
            'amount' => MinorUnits::toAmount($refund->amount, $refund->currency),
            'currency' => $refund->currency,
            'reason' => $refund->reason,
            'failureReason' => $refund->failureReason,
            'createdAt' => $refund->createdAt->format(\DATE_ATOM),
        ];
    }
}
