<?php declare(strict_types=1);

namespace Aaix\StripePayments\Transaction;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class OrderMatcher
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param list<Transaction> $transactions
     *
     * @return list<Transaction>
     */
    public function match(array $transactions): array
    {
        $byIntent = $this->ordersByIntent(array_values(array_filter(array_column($transactions, 'intentRef'))));
        $byNumber = $this->ordersByNumber(array_values(array_unique(array_merge(...array_map(self::mentionedNumbers(...), $transactions)))));

        return array_map(static function (Transaction $transaction) use ($byIntent, $byNumber): Transaction {
            $order = $byIntent[$transaction->intentRef ?? ''] ?? null;
            foreach ($order === null ? self::mentionedNumbers($transaction) : [] as $number) {
                $order ??= $byNumber[$number] ?? null;
            }

            return $order === null ? $transaction : $transaction->withOrder($order['id'], $order['number']);
        }, $transactions);
    }

    /**
     * @return list<string>
     */
    private static function mentionedNumbers(Transaction $transaction): array
    {
        // A payment that names its order was made by this plugin; if it is unknown here, it belongs to another shop on the same account.
        if ($transaction->intentRef === null || $transaction->orderNumber !== null) {
            return [];
        }

        return preg_split('/[^\w-]+/u', (string) $transaction->description, 20, \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param list<string> $intentRefs
     *
     * @return array<string, array{id: string, number: string}>
     */
    private function ordersByIntent(array $intentRefs): array
    {
        return $this->orders(
            'SELECT payment.payment_intent_ref, LOWER(HEX(orders.id)) AS id, orders.order_number AS number FROM aaix_stripe_payment payment
             INNER JOIN `order` orders ON orders.id = payment.order_id AND orders.version_id = :version
             WHERE payment.payment_intent_ref IN (:references)',
            $intentRefs,
        );
    }

    /**
     * @param list<string> $numbers
     *
     * @return array<string, array{id: string, number: string}>
     */
    private function ordersByNumber(array $numbers): array
    {
        return $this->orders(
            'SELECT orders.order_number, LOWER(HEX(orders.id)) AS id, orders.order_number AS number FROM `order` orders
             WHERE orders.version_id = :version AND orders.order_number IN (:references)',
            $numbers,
        );
    }

    /**
     * @param list<string> $references
     *
     * @return array<string, array{id: string, number: string}>
     */
    private function orders(string $sql, array $references): array
    {
        return $references === [] ? [] : $this->connection->fetchAllAssociativeIndexed(
            $sql,
            ['version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'references' => $references],
            ['references' => ArrayParameterType::STRING],
        );
    }
}
