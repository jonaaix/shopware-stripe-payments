<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payment;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class PaymentRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function create(string $accountId, string $orderId, string $orderTransactionId, string $methodType, int $amount, string $currency): Payment
    {
        $id = Uuid::randomHex();
        $this->connection->insert('aaix_stripe_payment', [
            'id' => Uuid::fromHexToBytes($id),
            'account_id' => Uuid::fromHexToBytes($accountId),
            'order_id' => Uuid::fromHexToBytes($orderId),
            'order_transaction_id' => Uuid::fromHexToBytes($orderTransactionId),
            'order_transaction_version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            'method_type' => $methodType,
            'status' => PaymentStatus::Created->value,
            'currency' => strtoupper($currency),
            'amount' => $amount,
            'created_at' => self::format(new \DateTimeImmutable()),
        ]);

        return $this->find($id) ?? throw new \LogicException('The payment was not stored.');
    }

    public function find(string $id): ?Payment
    {
        return Uuid::isValid($id) ? $this->first('id = ?', Uuid::fromHexToBytes($id)) : null;
    }

    public function findByIntent(string $intentRef): ?Payment
    {
        return $this->first('payment_intent_ref = ?', $intentRef);
    }

    public function findByCustomer(string $customerRef): ?Payment
    {
        return $this->first('customer_ref = ?', $customerRef);
    }

    public function latestForTransaction(string $orderTransactionId): ?Payment
    {
        return $this->first('order_transaction_id = ?', Uuid::fromHexToBytes($orderTransactionId));
    }

    public function leadingForTransaction(string $orderTransactionId): ?Payment
    {
        return self::leading(array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM aaix_stripe_payment WHERE order_transaction_id = ? ORDER BY created_at DESC',
            [Uuid::fromHexToBytes($orderTransactionId)],
        )));
    }

    public function leadingForOrder(string $orderId): ?Payment
    {
        return self::leading($this->forOrder($orderId));
    }

    /**
     * @return list<Payment> newest first
     */
    public function forCustomer(string $customerId): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT payment.* FROM aaix_stripe_payment payment
             INNER JOIN order_customer customer ON customer.order_id = payment.order_id AND customer.order_version_id = customer.version_id
             WHERE customer.customer_id = ? AND customer.version_id = ? ORDER BY payment.created_at DESC',
            [Uuid::fromHexToBytes($customerId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ));
    }

    /**
     * @return list<Payment> newest first
     */
    public function forOrder(string $orderId): array
    {
        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM aaix_stripe_payment WHERE order_id = ? ORDER BY created_at DESC',
            [Uuid::fromHexToBytes($orderId)],
        ));
    }

    /**
     * @return list<Payment>
     */
    public function dueForSync(\DateTimeImmutable $now, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM aaix_stripe_payment
             WHERE (sync_due = 1 AND synced_at < :retry)
                OR (status IN (:undecided)
                    AND created_at BETWEEN :oldest AND :settled
                    AND (synced_at IS NULL OR synced_at < :slow OR (created_at > :recent AND synced_at < :fast)))
             ORDER BY synced_at IS NOT NULL, synced_at
             LIMIT ' . $limit,
            [
                'undecided' => array_column(PaymentStatus::undecided(), 'value'),
                'oldest' => self::format($now->modify('-60 days')),
                'settled' => self::format($now->modify('-' . PaymentSynchronizer::OUTCOME_WINDOW_SECONDS . ' seconds')),
                'recent' => self::format($now->modify('-1 day')),
                'fast' => self::format($now->modify('-4 minutes')),
                'retry' => self::format($now->modify('-1 hour')),
                'slow' => self::format($now->modify('-6 hours')),
            ],
            ['undecided' => ArrayParameterType::STRING],
        );

        return array_map(self::hydrate(...), $rows);
    }

    public function record(Payment $payment, IntentSnapshot $snapshot, ?string $disputeStatus): Payment
    {
        $source = $snapshot->source ?? $payment->source;

        return $this->update($payment, [
            'payment_intent_ref' => $snapshot->intentRef,
            'customer_ref' => $snapshot->customerRef,
            'status' => $snapshot->status->value,
            'method_label' => $snapshot->methodLabel ?? $payment->methodLabel,
            'amount_received' => $snapshot->amountReceived,
            'amount_refunded' => $snapshot->amountRefunded,
            'fee' => $snapshot->fee,
            'net' => $snapshot->net,
            'settlement_currency' => $snapshot->settlementCurrency,
            'risk_level' => $snapshot->riskLevel,
            'dispute_status' => $disputeStatus,
            'failure_reason' => $snapshot->failureReason,
            'next_step' => $snapshot->nextStep === null ? null : json_encode($snapshot->nextStep, \JSON_THROW_ON_ERROR),
            'card_brand' => $source->brand,
            'card_funding' => $source->funding,
            'source_country' => $source->country,
            'wallet' => $source->wallet,
            'is_authenticated' => (int) $source->isAuthenticated,
        ]);
    }

    public function recordSurplus(Payment $payment, int $surplus): Payment
    {
        return $this->update($payment, ['amount_surplus' => $surplus]);
    }

    public function markFailed(Payment $payment, PaymentStatus $status, ?string $reason): Payment
    {
        return $this->update($payment, ['status' => $status->value, 'failure_reason' => $reason]);
    }

    public function moveToTransaction(Payment $payment, string $orderTransactionId): Payment
    {
        return $this->update($payment, ['order_transaction_id' => Uuid::fromHexToBytes($orderTransactionId)]);
    }

    public function retryLater(Payment $payment): void
    {
        $this->update($payment, ['sync_due' => 1]);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function update(Payment $payment, array $changes): Payment
    {
        $this->connection->update(
            'aaix_stripe_payment',
            ['sync_due' => 0, ...$changes, 'synced_at' => self::format(new \DateTimeImmutable())],
            ['id' => Uuid::fromHexToBytes($payment->id)],
        );

        return $this->find($payment->id) ?? $payment;
    }

    /**
     * @param list<Payment> $payments newest first
     */
    private static function leading(array $payments): ?Payment
    {
        $committed = array_values(array_filter($payments, static fn (Payment $payment) => $payment->status->isCommitted()));
        $holding = array_values(array_filter($committed, static fn (Payment $payment) => $payment->holdsMoney()));

        return $holding[0] ?? $committed[0] ?? $payments[0] ?? null;
    }

    private function first(string $condition, string $value): ?Payment
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM aaix_stripe_payment WHERE ' . $condition . ' ORDER BY created_at DESC LIMIT 1',
            [$value],
        );

        return $row === false ? null : self::hydrate($row);
    }

    private static function format(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Payment
    {
        return new Payment(
            Uuid::fromBytesToHex($row['id']),
            Uuid::fromBytesToHex($row['account_id']),
            Uuid::fromBytesToHex($row['order_id']),
            Uuid::fromBytesToHex($row['order_transaction_id']),
            $row['payment_intent_ref'],
            $row['method_type'],
            $row['method_label'],
            PaymentStatus::from($row['status']),
            $row['currency'],
            (int) $row['amount'],
            (int) $row['amount_received'],
            (int) $row['amount_refunded'],
            $row['fee'] === null ? null : (int) $row['fee'],
            $row['net'] === null ? null : (int) $row['net'],
            $row['settlement_currency'],
            $row['risk_level'],
            $row['dispute_status'],
            $row['failure_reason'],
            NextStep::fromArray($row['next_step'] === null ? null : json_decode($row['next_step'], true, 512, \JSON_THROW_ON_ERROR)),
            new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC')),
            new PaymentSource($row['card_brand'], $row['card_funding'], $row['source_country'], $row['wallet'], (bool) $row['is_authenticated']),
            $row['customer_ref'],
            (int) $row['amount_surplus'],
        );
    }
}
