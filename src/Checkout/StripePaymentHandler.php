<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Aaix\StripePayments\Account\Account;
use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Api\StripeException;
use Aaix\StripePayments\Payment\MinorUnits;
use Aaix\StripePayments\Payment\NextStep;
use Aaix\StripePayments\Payment\Payment;
use Aaix\StripePayments\Payment\PaymentRepository;
use Aaix\StripePayments\Payment\PaymentStatus;
use Aaix\StripePayments\Payment\PaymentSynchronizer;
use Aaix\StripePayments\Payment\TransactionStateUpdater;
use Aaix\StripePayments\PaymentMethod\StripeMethod;
use Aaix\StripePayments\PaymentMethod\StripeMethodAvailability;
use Aaix\StripePayments\PaymentMethod\StripeMethodCatalog;
use Aaix\StripePayments\Subscription\SavedMethodException;
use Aaix\StripePayments\Subscription\SavedMethodReader;
use Aaix\StripePayments\Subscription\SubscriptionContext;
use Aaix\StripePayments\Subscription\SubscriptionPaymentRepository;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AbstractPaymentHandler;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\PaymentHandlerType;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

#[AutoconfigureTag('shopware.payment.method')]
final class StripePaymentHandler extends AbstractPaymentHandler
{
    public const CONFIRMATION_TOKEN_FIELD = 'aaixStripeConfirmationToken';

    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly StripeClientFactory $clients,
        private readonly StripeMethodCatalog $catalog,
        private readonly StripeMethodAvailability $availability,
        private readonly OrderTransactionLoader $transactions,
        private readonly PaymentIntentRequestBuilder $requests,
        private readonly EarlierPaymentResolver $earlierPayments,
        private readonly PaymentRepository $payments,
        private readonly PaymentSynchronizer $synchronizer,
        private readonly TransactionStateUpdater $states,
        private readonly OrderTransactionStateHandler $stateHandler,
        private readonly OrderLocks $locks,
        private readonly SubscriptionPaymentRepository $subscriptionPayments,
        private readonly SavedMethodReader $savedMethods,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(PaymentHandlerType $type, string $paymentMethodId, Context $context): bool
    {
        return $type === PaymentHandlerType::RECURRING && $this->catalog->findByPaymentMethodId($paymentMethodId)?->isReusable === true;
    }

    public function validate(Cart $cart, RequestDataBag $dataBag, SalesChannelContext $context): ?Struct
    {
        $paymentMethod = $context->getPaymentMethod();
        if (!$this->availability->isAvailable($paymentMethod, $context)) {
            throw PaymentException::validatePreparedPaymentInterrupted('The Stripe payment method is not available for this order.');
        }

        $needsDetails = $this->catalog->findByTechnicalName($paymentMethod->getTechnicalName())?->collectsDetails;
        if ($needsDetails && $cart->getPrice()->getTotalPrice() > 0 && self::confirmationToken($dataBag->get(self::CONFIRMATION_TOKEN_FIELD)) === null) {
            throw PaymentException::validatePreparedPaymentInterrupted('The payment details are missing.');
        }

        return null;
    }

    public function pay(Request $request, PaymentTransactionStruct $transaction, Context $context, ?Struct $validateStruct): ?RedirectResponse
    {
        $orderTransaction = $this->transactions->load($transaction->getOrderTransactionId(), $context);
        if ($orderTransaction->getAmount()->getTotalPrice() <= 0) {
            $this->stateHandler->paid($orderTransaction->getId(), $context);

            return null;
        }

        $order = $orderTransaction->getOrder() ?? throw PaymentException::invalidTransaction($orderTransaction->getId());
        $lock = $this->locks->acquire($order->getId());

        try {
            $covering = $this->earlierPayments->findCoveringPayment($order->getId(), self::amountDue($orderTransaction, $order));
            if ($covering !== null) {
                $this->adopt($covering, $orderTransaction, $context);

                return null;
            }

            return $this->charge($request, $transaction, $orderTransaction, $order, $context);
        } catch (StripeException $e) {
            throw $this->interrupted($orderTransaction->getId(), $e);
        } catch (PaymentBlockedException $e) {
            $this->logger->error($e->getMessage(), ['orderId' => $order->getId(), 'paymentIntent' => $e->payment->intentRef]);

            throw PaymentException::asyncProcessInterrupted($orderTransaction->getId(), $e->getMessage(), $e);
        } finally {
            $lock->release();
        }
    }

    public function recurring(PaymentTransactionStruct $transaction, Context $context): void
    {
        $orderTransaction = $this->transactions->load($transaction->getOrderTransactionId(), $context);
        if ($orderTransaction->getAmount()->getTotalPrice() <= 0) {
            $this->stateHandler->paid($orderTransaction->getId(), $context);

            return;
        }

        $order = $orderTransaction->getOrder() ?? throw PaymentException::invalidTransaction($orderTransaction->getId());
        $lock = $this->locks->acquire($order->getId());

        try {
            $covering = $this->earlierPayments->findCoveringPayment($order->getId(), self::amountDue($orderTransaction, $order));
            if ($covering !== null) {
                $this->adopt($covering, $orderTransaction, $context);

                return;
            }

            $this->chargeAgain(SubscriptionContext::subscriptionIds($transaction), $orderTransaction, $order, $context);
        } catch (StripeException|SavedMethodException|PaymentBlockedException $e) {
            throw PaymentException::recurringInterrupted($orderTransaction->getId(), $e->getMessage(), $e);
        } finally {
            $lock->release();
        }
    }

    public function finalize(Request $request, PaymentTransactionStruct $transaction, Context $context): void
    {
        $orderTransactionId = $transaction->getOrderTransactionId();
        $payment = $this->payments->latestForTransaction($orderTransactionId) ?? throw PaymentException::invalidTransaction($orderTransactionId);

        try {
            $payment = $this->synchronizer->refresh($payment);
        } catch (StripeException $e) {
            // The outcome is unknown, so the order stays unconfirmed until the webhook or the reconciliation settles it.
            $this->logger->warning('The payment result could not be read after the return from Stripe.', $this->logContext($orderTransactionId, $e));

            return;
        }

        if ($payment->status->isCommitted()) {
            $this->states->apply($payment, $context);

            return;
        }

        // The webhook can overtake the customer's return.
        if ($this->states->isSettled($orderTransactionId)) {
            return;
        }

        $isAlreadyFailed = $this->states->currentState($orderTransactionId) === OrderTransactionStates::STATE_FAILED;
        if ($payment->status === PaymentStatus::RequiresAction && !$isAlreadyFailed) {
            throw PaymentException::customerCanceled($orderTransactionId, 'The customer returned without completing the payment.');
        }

        throw PaymentException::asyncFinalizeInterrupted($orderTransactionId, $payment->failureReason ?? $payment->status->value);
    }

    private function charge(
        Request $request,
        PaymentTransactionStruct $transaction,
        OrderTransactionEntity $orderTransaction,
        OrderEntity $order,
        Context $context,
    ): ?RedirectResponse {
        $method = $this->methodOf($orderTransaction);
        $account = $this->accountFor($order, $orderTransaction->getId());
        $token = $method->collectsDetails ? self::confirmationToken($request->request->get(self::CONFIRMATION_TOKEN_FIELD)) : null;
        if ($method->collectsDetails && $token === null) {
            throw PaymentException::asyncProcessInterrupted($orderTransaction->getId(), 'The payment details are missing.');
        }
        $subscriptionIds = SubscriptionContext::subscriptionIds($transaction);
        if ($subscriptionIds !== [] && !$method->isReusable) {
            throw PaymentException::asyncProcessInterrupted($orderTransaction->getId(), 'The payment method cannot be charged again for a subscription.');
        }

        $client = $this->clients->forAccount($account);
        $customerRef = $method->type === 'customer_balance' || $subscriptionIds !== []
            ? (string) $client->post('customers', $this->requests->customer($order))['id']
            : null;
        $payment = $this->createPayment($account->id, $method, $orderTransaction, $order);
        $this->subscriptionPayments->assign($payment, $subscriptionIds);
        $payment = $this->confirm($payment, $this->requests->build(
            $payment,
            $method,
            $order,
            (string) $transaction->getReturnUrl(),
            $token,
            $customerRef,
            $subscriptionIds === [] ? null : MandateAcceptance::by($request),
        ), $client);
        if ($payment->status === PaymentStatus::RequiresPaymentMethod || $payment->status === PaymentStatus::Canceled) {
            throw PaymentException::asyncProcessInterrupted($orderTransaction->getId(), $payment->failureReason ?? 'The payment was declined.');
        }
        $this->states->apply($payment, $context);

        return $payment->nextStep?->kind === NextStep::REDIRECT ? new RedirectResponse((string) $payment->nextStep->url) : null;
    }

    /**
     * @param list<string> $subscriptionIds
     */
    private function chargeAgain(array $subscriptionIds, OrderTransactionEntity $orderTransaction, OrderEntity $order, Context $context): void
    {
        $method = $this->methodOf($orderTransaction);
        $saved = $this->savedMethods->read($subscriptionIds, $method->type);
        $payment = $this->createPayment($saved->accountId, $method, $orderTransaction, $order);
        $this->subscriptionPayments->assign($payment, $subscriptionIds);
        $payment = $this->confirm($payment, $this->requests->buildRenewal($payment, $saved, $order), $this->synchronizer->clientFor($payment));
        if (!$payment->status->isCommitted()) {
            throw PaymentException::recurringInterrupted($orderTransaction->getId(), $payment->failureReason ?? $payment->status->value);
        }
        $this->states->apply($payment, $context);
    }

    private function createPayment(string $accountId, StripeMethod $method, OrderTransactionEntity $orderTransaction, OrderEntity $order): Payment
    {
        return $this->payments->create(
            $accountId,
            $order->getId(),
            $orderTransaction->getId(),
            $method->type,
            self::amountDue($orderTransaction, $order),
            (string) $order->getCurrency()?->getIsoCode(),
        );
    }

    /**
     * @param array<string, mixed> $request
     */
    private function confirm(Payment $payment, array $request, StripeClient $client): Payment
    {
        try {
            $intent = $client->post('payment_intents', $request, $payment->id);
        } catch (StripeException $e) {
            if ($e->paymentIntent !== null) {
                return $this->synchronizer->record($payment, $e->paymentIntent, $client);
            }
            if (!$e->isOutcomeUnknown) {
                $this->payments->markFailed($payment, PaymentStatus::Abandoned, $e->reason());
            }

            throw $e;
        }

        return $this->synchronizer->record($payment, $intent, $client);
    }

    private function adopt(Payment $payment, OrderTransactionEntity $orderTransaction, Context $context): void
    {
        if ($payment->orderTransactionId !== $orderTransaction->getId()) {
            $original = $this->transactions->load($payment->orderTransactionId, $context);
            $this->transactions->changePaymentMethod($orderTransaction->getId(), $original->getPaymentMethodId(), $context);
            $payment = $this->payments->moveToTransaction($payment, $orderTransaction->getId());
        }
        $this->states->apply($payment, $context);
    }

    private function methodOf(OrderTransactionEntity $orderTransaction): StripeMethod
    {
        return $this->catalog->findByTechnicalName($orderTransaction->getPaymentMethod()?->getTechnicalName())
            ?? throw PaymentException::unknownPaymentMethodById($orderTransaction->getPaymentMethodId());
    }

    private function accountFor(OrderEntity $order, string $orderTransactionId): Account
    {
        return $this->accounts->forSalesChannel($order->getSalesChannelId())
            ?? throw PaymentException::asyncProcessInterrupted($orderTransactionId, 'No Stripe account is assigned to the sales channel.');
    }

    private function interrupted(string $orderTransactionId, StripeException $e): PaymentException
    {
        $this->logger->error('Stripe did not accept the payment.', $this->logContext($orderTransactionId, $e));

        return PaymentException::asyncProcessInterrupted($orderTransactionId, $e->getMessage(), $e);
    }

    /**
     * @return array<string, mixed>
     */
    private function logContext(string $orderTransactionId, StripeException $e): array
    {
        return [
            'orderTransactionId' => $orderTransactionId,
            'reason' => $e->getMessage(),
            'code' => $e->reason(),
            'stripeRequest' => $e->requestRef,
        ];
    }

    private static function amountDue(OrderTransactionEntity $orderTransaction, OrderEntity $order): int
    {
        return MinorUnits::fromAmount($orderTransaction->getAmount()->getTotalPrice(), (string) $order->getCurrency()?->getIsoCode());
    }

    private static function confirmationToken(mixed $value): ?string
    {
        return \is_string($value) && preg_match('/^ctoken_\w+$/', $value) === 1 ? $value : null;
    }
}
