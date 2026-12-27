<?php declare(strict_types=1);

namespace Aaix\StripePayments\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

final class Migration1798405260CreateRules extends MigrationStep
{
    private const FLOW_ONLY = '["flow-condition"]';

    /**
     * Each inner list of conditions is one alternative.
     *
     * @var array<string, array{names: array{en: string, de: string}, areas: string|null, alternatives: list<list<array{string, array<string, mixed>}>>}>
     */
    private const RULES = [
        'aaix_stripe_check_before_shipping' => [
            'names' => ['en' => 'Stripe: Check before shipping', 'de' => 'Stripe: Vor Versand prüfen'],
            'areas' => self::FLOW_ONLY,
            'alternatives' => [
                [['aaixStripeRiskLevel', ['operator' => '=', 'values' => ['elevated', 'highest']]]],
                [['aaixStripeForeignSource', ['value' => true]], ['aaixStripeAuthenticated', ['value' => false]]],
            ],
        ],
        'aaix_stripe_dispute_needs_response' => [
            'names' => ['en' => 'Stripe: Chargeback needs a response', 'de' => 'Stripe: Rückbuchung braucht Antwort'],
            'areas' => self::FLOW_ONLY,
            'alternatives' => [[['aaixStripeDisputeStatus', ['operator' => '=', 'values' => ['needs_response']]]]],
        ],
        'aaix_stripe_test_order' => [
            'names' => ['en' => 'Stripe: Test order', 'de' => 'Stripe: Testbestellung'],
            'areas' => null,
            'alternatives' => [[['aaixStripeTestMode', ['value' => true]]]],
        ],
        'aaix_stripe_customer_with_chargeback' => [
            'names' => ['en' => 'Stripe: Customer with an earlier chargeback', 'de' => 'Stripe: Kunde mit früherer Rückbuchung'],
            'areas' => null,
            'alternatives' => [[['aaixStripeCustomerDisputes', ['operator' => '>=', 'count' => 1]]]],
        ],
        'aaix_stripe_regular_customer' => [
            'names' => ['en' => 'Stripe: Regular customer', 'de' => 'Stripe: Stammkunde'],
            'areas' => null,
            'alternatives' => [[['aaixStripeCustomerPayments', ['operator' => '>=', 'count' => 3]]]],
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1798405260;
    }

    public function update(Connection $connection): void
    {
        $language = str_starts_with($this->systemLocale($connection), 'de') ? 'de' : 'en';
        foreach (self::RULES as $key => $rule) {
            $connection->transactional(fn () => $this->create($connection, self::idOf($key), $rule['names'][$language], $rule['areas'], $rule['alternatives']));
        }
    }

    /**
     * Rules that are used somewhere stay, because removing them would change what they control.
     */
    public static function removeUnused(Connection $connection): void
    {
        foreach (array_keys(self::RULES) as $key) {
            try {
                $connection->executeStatement(
                    'DELETE FROM rule WHERE id = ? AND (areas IS NULL OR JSON_LENGTH(areas) = 0 OR (JSON_LENGTH(areas) = 1 AND JSON_CONTAINS(areas, \'"flow-condition"\')))',
                    [Uuid::fromHexToBytes(self::idOf($key))],
                );
            } catch (ForeignKeyConstraintViolationException) {
                // Shopware's own record of where a rule is used can be out of date.
                continue;
            }
        }
    }

    private static function idOf(string $key): string
    {
        return Uuid::fromStringToHex($key);
    }

    /**
     * @param list<list<array{string, array<string, mixed>}>> $alternatives
     */
    private function create(Connection $connection, string $id, string $name, ?string $areas, array $alternatives): void
    {
        $ruleId = Uuid::fromHexToBytes($id);
        if ($connection->fetchOne('SELECT 1 FROM rule WHERE id = ?', [$ruleId]) !== false) {
            return;
        }

        $connection->insert('rule', ['id' => $ruleId, 'name' => $name, 'priority' => 100, 'areas' => $areas, 'created_at' => self::now()]);
        $root = $this->addCondition($connection, $ruleId, null, 'orContainer', [], 0);
        foreach ($alternatives as $position => $conditions) {
            $group = $this->addCondition($connection, $ruleId, $root, 'andContainer', [], $position);
            foreach ($conditions as $index => [$type, $value]) {
                $this->addCondition($connection, $ruleId, $group, $type, $value, $index);
            }
        }
    }

    /**
     * @param array<string, mixed> $value
     */
    private function addCondition(Connection $connection, string $ruleId, ?string $parentId, string $type, array $value, int $position): string
    {
        $id = Uuid::randomBytes();
        $connection->insert('rule_condition', [
            'id' => $id,
            'type' => $type,
            'rule_id' => $ruleId,
            'parent_id' => $parentId,
            'value' => json_encode($value, \JSON_THROW_ON_ERROR),
            'position' => $position,
            'created_at' => self::now(),
        ]);

        return $id;
    }

    private function systemLocale(Connection $connection): string
    {
        return (string) $connection->fetchOne(
            'SELECT locale.code FROM language INNER JOIN locale ON locale.id = language.locale_id WHERE language.id = ?',
            [Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
