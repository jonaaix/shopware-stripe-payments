<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests;

use GuzzleHttp\Psr7\Response;

final class StripeSamples
{
    /**
     * @param array<string, mixed> ...$items
     */
    public static function page(bool $hasMore, array ...$items): Response
    {
        return new Response(200, [], json_encode(['data' => $items, 'has_more' => $hasMore], \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function transaction(string $ref, string $time, string $category, int $amount, int $fee = 0, ?string $order = null, array $changes = []): array
    {
        return [
            'id' => $ref,
            'reporting_category' => $category,
            'amount' => $amount,
            'fee' => $fee,
            'net' => $amount - $fee,
            'currency' => 'eur',
            'created' => (new \DateTimeImmutable($time))->getTimestamp(),
            'available_on' => (new \DateTimeImmutable($time))->modify('+3 days')->getTimestamp(),
            'description' => null,
            'source' => ['object' => 'charge', 'id' => 'ch_' . $ref, 'payment_intent' => 'pi_' . $ref, 'description' => $order, 'metadata' => []],
            ...$changes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payoutTransaction(string $payoutRef, string $time, int $amount): array
    {
        return self::transaction('txn_' . $payoutRef, $time, 'payout', -$amount, changes: ['source' => ['object' => 'payout', 'id' => $payoutRef]]);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function payout(string $ref, string $time, int $amount, array $changes = []): array
    {
        $created = new \DateTimeImmutable($time);

        return [
            'id' => $ref,
            'amount' => $amount,
            'currency' => 'eur',
            'created' => $created->getTimestamp(),
            'arrival_date' => $created->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0)->getTimestamp(),
            'automatic' => true,
            'reconciliation_status' => 'completed',
            'status' => 'paid',
            ...$changes,
        ];
    }
}
