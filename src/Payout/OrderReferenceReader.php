<?php declare(strict_types=1);

namespace Aaix\StripePayments\Payout;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class OrderReferenceReader
{
    private const INVOICE_TYPES = ['invoice', 'zugferd_invoice', 'zugferd_embedded_invoice'];
    private const CANCELLATION_TYPES = ['storno', 'zugferd_cancellation_invoice', 'zugferd_embedded_cancellation_invoice'];

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return array<string, OrderReference> by order id
     */
    public function forPayouts(MonthlyPayouts $payouts): array
    {
        $transactions = array_merge($payouts->transactions, ...array_column($payouts->statements, 'transactions'));
        $orderIds = array_values(array_unique(array_filter(array_column($transactions, 'orderId'))));
        if ($orderIds === []) {
            return [];
        }
        $customerNumbers = $this->customerNumbers($orderIds);
        $invoiceNumbers = $this->invoiceNumbers($orderIds);

        return array_combine($orderIds, array_map(
            static fn (string $orderId) => new OrderReference($invoiceNumbers[$orderId] ?? [], $customerNumbers[$orderId] ?? null),
            $orderIds,
        ));
    }

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, string|null>
     */
    private function customerNumbers(array $orderIds): array
    {
        return $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(order_id)), customer_number FROM order_customer
             WHERE version_id = :version AND order_version_id = :version AND order_id IN (:orders)',
            ['version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'orders' => Uuid::fromHexToBytesList($orderIds)],
            ['orders' => ArrayParameterType::BINARY],
        );
    }

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, list<string>>
     */
    private function invoiceNumbers(array $orderIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(invoice.order_id)) AS order_id, invoice.document_number, MIN(cancellation.id IS NOT NULL) AS is_cancelled
             FROM document invoice
             INNER JOIN document_type type ON type.id = invoice.document_type_id AND type.technical_name IN (:invoices)
             LEFT JOIN document cancellation ON cancellation.referenced_document_id = invoice.id
                AND cancellation.document_type_id IN (SELECT id FROM document_type WHERE technical_name IN (:cancellations))
             WHERE invoice.order_id IN (:orders) AND invoice.document_number > \'\'
             GROUP BY invoice.order_id, invoice.document_number
             ORDER BY is_cancelled, MAX(invoice.created_at) DESC',
            ['invoices' => self::INVOICE_TYPES, 'cancellations' => self::CANCELLATION_TYPES, 'orders' => Uuid::fromHexToBytesList($orderIds)],
            ['invoices' => ArrayParameterType::STRING, 'cancellations' => ArrayParameterType::STRING, 'orders' => ArrayParameterType::BINARY],
        );

        $numbers = [];
        foreach ($rows as $row) {
            $numbers[$row['order_id']][] = $row['document_number'];
        }

        return $numbers;
    }
}
