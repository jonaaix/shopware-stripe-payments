<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\Exception\IllegalTransitionException;

final readonly class TransactionStateUpdater
{
    private const BEHIND_STRIPE = [
        OrderTransactionStates::STATE_OPEN,
        OrderTransactionStates::STATE_UNCONFIRMED,
        OrderTransactionStates::STATE_IN_PROGRESS,
        OrderTransactionStates::STATE_AUTHORIZED,
        OrderTransactionStates::STATE_FAILED,
        OrderTransactionStates::STATE_PAID,
    ];

    private const SETTLED = [
        OrderTransactionStates::STATE_PAID,
        OrderTransactionStates::STATE_PARTIALLY_PAID,
        OrderTransactionStates::STATE_PARTIALLY_REFUNDED,
        OrderTransactionStates::STATE_REFUNDED,
    ];

    /**
     * @var array<string, array<string, list<string>>>
     */
    private const DETOURS = [
        OrderTransactionStates::STATE_PARTIALLY_REFUNDED => [
            OrderTransactionStates::STATE_PAID => [OrderTransactionStates::STATE_OPEN],
            OrderTransactionStates::STATE_CHARGEBACK => [OrderTransactionStates::STATE_OPEN, OrderTransactionStates::STATE_PAID],
        ],
    ];

    private const NEEDS_PAID_FIRST = [
        OrderTransactionStates::STATE_PARTIALLY_REFUNDED,
        OrderTransactionStates::STATE_REFUNDED,
        OrderTransactionStates::STATE_CHARGEBACK,
    ];

    public function __construct(
        private OrderTransactionStateHandler $stateHandler,
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function follow(Payment $before, Payment $after, Context $context): void
    {
        $hasMoved = TransactionStateMapper::targetState($before) !== TransactionStateMapper::targetState($after);
        // Without news from Stripe, a state that was set by hand stays.
        if ($hasMoved || \in_array($this->currentState($after->orderTransactionId), self::BEHIND_STRIPE, true)) {
            $this->apply($after, $context);
        }
    }

    public function apply(Payment $payment, Context $context): void
    {
        $target = TransactionStateMapper::targetState($payment);
        $current = $this->currentState($payment->orderTransactionId);
        if ($target === null || $current === null || $target === $current) {
            return;
        }
        // The order was settled in another way, such as a bank transfer, so an attempt without money has no say.
        if ($payment->status !== PaymentStatus::Succeeded && \in_array($current, self::SETTLED, true)) {
            return;
        }
        // A payment the customer has already left must not reopen a failed or cancelled transaction.
        if ($target === OrderTransactionStates::STATE_UNCONFIRMED && $current !== OrderTransactionStates::STATE_OPEN) {
            return;
        }

        try {
            $this->move($payment->orderTransactionId, $current, $target, $context);
        } catch (IllegalTransitionException) {
            $this->logger->warning('The order payment state cannot follow Stripe.', [
                'orderTransactionId' => $payment->orderTransactionId,
                'paymentIntent' => $payment->intentRef,
                'current' => $current,
                'target' => $target,
            ]);
        }
    }

    public function currentState(string $orderTransactionId): ?string
    {
        $state = $this->connection->fetchOne(
            'SELECT state.technical_name FROM order_transaction
             INNER JOIN state_machine_state state ON state.id = order_transaction.state_id
             WHERE order_transaction.id = ? AND order_transaction.version_id = ?',
            [Uuid::fromHexToBytes($orderTransactionId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return $state === false ? null : $state;
    }

    private function move(string $orderTransactionId, string $current, string $target, Context $context): void
    {
        foreach (self::detour($current, $target) as $step) {
            $this->transitionQuietly($orderTransactionId, $step, $context);
        }

        $isReturn = \in_array($current, [OrderTransactionStates::STATE_PARTIALLY_REFUNDED, OrderTransactionStates::STATE_CHARGEBACK], true)
            && \in_array($target, [OrderTransactionStates::STATE_PAID, OrderTransactionStates::STATE_PARTIALLY_REFUNDED], true);
        $isReturn
            ? $this->transitionQuietly($orderTransactionId, $target, $context)
            : $this->transition($orderTransactionId, $target, $context);
    }

    /**
     * @return list<string>
     */
    private static function detour(string $current, string $target): array
    {
        $isDirect = !\in_array($target, self::NEEDS_PAID_FIRST, true)
            || \in_array($current, [OrderTransactionStates::STATE_PAID, OrderTransactionStates::STATE_PARTIALLY_REFUNDED], true);

        return self::DETOURS[$current][$target] ?? ($isDirect ? [] : [OrderTransactionStates::STATE_PAID]);
    }

    private function transitionQuietly(string $orderTransactionId, string $target, Context $context): void
    {
        $quiet = clone $context;
        // Every state change mails the customer, who already got that mail the first time.
        $quiet->addState(Context::SKIP_TRIGGER_FLOW);
        $this->transition($orderTransactionId, $target, $quiet);
    }

    private function transition(string $orderTransactionId, string $target, Context $context): void
    {
        match ($target) {
            OrderTransactionStates::STATE_OPEN => $this->stateHandler->reopen($orderTransactionId, $context),
            OrderTransactionStates::STATE_PAID => $this->stateHandler->paid($orderTransactionId, $context),
            OrderTransactionStates::STATE_IN_PROGRESS => $this->stateHandler->process($orderTransactionId, $context),
            OrderTransactionStates::STATE_AUTHORIZED => $this->stateHandler->authorize($orderTransactionId, $context),
            OrderTransactionStates::STATE_UNCONFIRMED => $this->stateHandler->processUnconfirmed($orderTransactionId, $context),
            OrderTransactionStates::STATE_FAILED => $this->stateHandler->fail($orderTransactionId, $context),
            OrderTransactionStates::STATE_CANCELLED => $this->stateHandler->cancel($orderTransactionId, $context),
            OrderTransactionStates::STATE_REFUNDED => $this->stateHandler->refund($orderTransactionId, $context),
            OrderTransactionStates::STATE_PARTIALLY_REFUNDED => $this->stateHandler->refundPartially($orderTransactionId, $context),
            OrderTransactionStates::STATE_CHARGEBACK => $this->stateHandler->chargeback($orderTransactionId, $context),
        };
    }
}
