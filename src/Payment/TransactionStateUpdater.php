<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Content\MailTemplate\Subscriber\MailSendSubscriberConfig;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Checkout\Order\OrderStates;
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

    private const BEHIND_RECEIVED_MONEY = [
        OrderTransactionStates::STATE_CANCELLED,
        OrderTransactionStates::STATE_PARTIALLY_PAID,
        OrderTransactionStates::STATE_CHARGEBACK,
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
        OrderTransactionStates::STATE_CANCELLED => [
            OrderTransactionStates::STATE_PARTIALLY_PAID => [OrderTransactionStates::STATE_OPEN],
        ],
        OrderTransactionStates::STATE_PARTIALLY_REFUNDED => [
            OrderTransactionStates::STATE_PAID => [OrderTransactionStates::STATE_OPEN],
            OrderTransactionStates::STATE_CHARGEBACK => [OrderTransactionStates::STATE_OPEN, OrderTransactionStates::STATE_PAID],
        ],
        OrderTransactionStates::STATE_REFUNDED => [
            OrderTransactionStates::STATE_PAID => [OrderTransactionStates::STATE_OPEN],
            OrderTransactionStates::STATE_PARTIALLY_REFUNDED => [OrderTransactionStates::STATE_OPEN, OrderTransactionStates::STATE_PAID],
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
        if ($hasMoved || $this->isBehindStripe($after)) {
            $this->apply($after, $context, $before->nextStep?->kind === NextStep::INSTRUCTIONS);
        }
    }

    public function apply(Payment $payment, Context $context, bool $hadInstructions = false): void
    {
        $target = $this->targetState($payment);
        $current = $this->currentState($payment->orderTransactionId);
        if ($target === null || $current === null || $target === $current) {
            return;
        }
        // The order was settled in another way, such as a bank transfer, so an attempt without money has no say.
        if ($payment->status !== PaymentStatus::Succeeded && \in_array($current, self::SETTLED, true)) {
            return;
        }
        // An order that already counts as paid, for example because staff said so, is not taken back.
        if ($target === OrderTransactionStates::STATE_PARTIALLY_PAID && \in_array($current, self::SETTLED, true)) {
            return;
        }
        // A payment the customer has already left must not reopen a failed or cancelled transaction.
        if ($target === OrderTransactionStates::STATE_UNCONFIRMED && $current !== OrderTransactionStates::STATE_OPEN) {
            return;
        }

        try {
            $this->move($payment, $current, $target, $hadInstructions, $context);
        } catch (IllegalTransitionException) {
            $this->logger->warning('The order payment state cannot follow Stripe.', [
                'orderTransactionId' => $payment->orderTransactionId,
                'paymentIntent' => $payment->intentRef,
                'current' => $current,
                'target' => $target,
            ]);
        }
    }

    public function leave(string $orderTransactionId, Context $context): void
    {
        if (\in_array($this->currentState($orderTransactionId), [OrderTransactionStates::STATE_OPEN, OrderTransactionStates::STATE_UNCONFIRMED], true)) {
            $this->transition($orderTransactionId, OrderTransactionStates::STATE_CANCELLED, $context);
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

    public function isSettled(string $orderTransactionId): bool
    {
        return \in_array($this->currentState($orderTransactionId), self::SETTLED, true);
    }

    private function targetState(Payment $payment): ?string
    {
        $target = TransactionStateMapper::targetState($payment);
        if ($target !== OrderTransactionStates::STATE_PAID || $payment->amountReceived >= $this->amountDue($payment)) {
            return $target;
        }
        $this->logger->warning('A Stripe payment is lower than the order.', ['orderId' => $payment->orderId, 'paymentIntent' => $payment->intentRef]);

        return OrderTransactionStates::STATE_PARTIALLY_PAID;
    }

    private function amountDue(Payment $payment): int
    {
        $amount = $this->connection->fetchOne(
            'SELECT JSON_UNQUOTE(JSON_EXTRACT(amount, \'$.totalPrice\')) FROM order_transaction WHERE id = ? AND version_id = ?',
            [Uuid::fromHexToBytes($payment->orderTransactionId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return MinorUnits::fromAmount((float) $amount, $payment->currency);
    }

    private function isBehindStripe(Payment $payment): bool
    {
        $current = $this->currentState($payment->orderTransactionId);
        $isBehind = \in_array($current, self::BEHIND_STRIPE, true)
            || ($current === OrderTransactionStates::STATE_PARTIALLY_REFUNDED && $payment->isFullyRefunded())
            || ($payment->status === PaymentStatus::Succeeded && !$payment->hasOpenDispute() && \in_array($current, self::BEHIND_RECEIVED_MONEY, true));

        return $isBehind && !$this->wasSetByHand($payment->orderTransactionId) && !$this->wasReplaced($payment->orderTransactionId);
    }

    private function wasReplaced(string $orderTransactionId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM order_transaction old
             INNER JOIN order_transaction newer ON newer.order_id = old.order_id AND newer.version_id = old.version_id AND newer.created_at > old.created_at
             WHERE old.id = ? AND old.version_id = ? LIMIT 1',
            [Uuid::fromHexToBytes($orderTransactionId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
    }

    private function wasSetByHand(string $orderTransactionId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT user_id IS NOT NULL OR integration_id IS NOT NULL FROM state_machine_history
             WHERE referenced_id = ? AND referenced_version_id = ? ORDER BY created_at DESC LIMIT 1',
            [Uuid::fromHexToBytes($orderTransactionId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
    }

    private function move(Payment $payment, string $current, string $target, bool $hadInstructions, Context $context): void
    {
        foreach (self::detour($current, $target) as $step) {
            $this->transitionQuietly($payment->orderTransactionId, $step, $context);
        }

        $isReturn = \in_array($current, self::NEEDS_PAID_FIRST, true)
            && \in_array($target, [OrderTransactionStates::STATE_PAID, OrderTransactionStates::STATE_PARTIALLY_REFUNDED], true);
        if ($isReturn) {
            $this->transitionQuietly($payment->orderTransactionId, $target, $context);

            return;
        }

        $isNews = match ($target) {
            OrderTransactionStates::STATE_UNCONFIRMED => false,
            OrderTransactionStates::STATE_PARTIALLY_PAID => !$this->isNoLongerExpected($payment),
            OrderTransactionStates::STATE_PAID => !$this->isNoLongerExpected($payment) && ($hadInstructions
                || $current === OrderTransactionStates::STATE_IN_PROGRESS
                || $this->hasUnsuccessfulAttempt($payment->orderId)
                || $this->hasDownloads($payment->orderId)),
            default => true,
        };
        $this->transition($payment->orderTransactionId, $target, $isNews ? $context : self::withoutMails($context));
    }

    private function isNoLongerExpected(Payment $payment): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM `order` INNER JOIN state_machine_state state ON state.id = `order`.state_id
             WHERE `order`.id = :order AND `order`.version_id = :version AND state.technical_name = :cancelled
             UNION
             SELECT 1 FROM order_transaction other INNER JOIN state_machine_state state ON state.id = other.state_id
             WHERE other.order_id = :order AND other.version_id = :version AND other.id <> :transaction AND state.technical_name IN (:settled)
             LIMIT 1',
            [
                'order' => Uuid::fromHexToBytes($payment->orderId),
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'transaction' => Uuid::fromHexToBytes($payment->orderTransactionId),
                'cancelled' => OrderStates::STATE_CANCELLED,
                'settled' => self::SETTLED,
            ],
            ['settled' => ArrayParameterType::STRING],
        );
    }

    private function hasUnsuccessfulAttempt(string $orderId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM order_transaction attempt
             INNER JOIN state_machine_history history ON history.referenced_id = attempt.id AND history.referenced_version_id = attempt.version_id
             INNER JOIN state_machine_state state ON state.id = history.to_state_id
             WHERE attempt.order_id = ? AND attempt.version_id = ? AND state.technical_name IN (?, ?) LIMIT 1',
            [
                Uuid::fromHexToBytes($orderId),
                Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                OrderTransactionStates::STATE_FAILED,
                OrderTransactionStates::STATE_CANCELLED,
            ],
        );
    }

    private function hasDownloads(string $orderId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM order_line_item item
             INNER JOIN order_line_item_download download ON download.order_line_item_id = item.id AND download.order_line_item_version_id = item.version_id
             WHERE item.order_id = ? AND item.version_id = ? LIMIT 1',
            [Uuid::fromHexToBytes($orderId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
    }

    private static function withoutMails(Context $context): Context
    {
        $silent = clone $context;
        $silent->addExtension(SendMailAction::MAIL_CONFIG_EXTENSION, new MailSendSubscriberConfig(true));

        return $silent;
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
            OrderTransactionStates::STATE_PARTIALLY_PAID => $this->stateHandler->payPartially($orderTransactionId, $context),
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
