<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Rule;

use Aaix\StripePayments\Migration\Migration1798405260CreateRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Rule\FlowRule;
use Shopware\Core\Framework\Rule\Rule;
use Symfony\Component\Validator\Validation;

final class ConditionCatalogTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../src/Resources/app/administration/src/';

    #[DataProvider('rules')]
    public function testIsOfferedInTheAdminWithAllItsTexts(Rule $rule): void
    {
        $scope = $rule instanceof FlowRule ? 'FLOW' : 'CHECKOUT_AND_FLOW';
        self::assertStringContainsString("    {$rule->getName()}: {$scope},", (string) file_get_contents(self::ADMIN . 'rule/index.js'));

        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents(self::ADMIN . "snippet/{$locale}.json"), true, 512, \JSON_THROW_ON_ERROR);
            self::assertStringStartsWith('Stripe: ', $snippets['aaix-stripe']['rule'][$rule->getName()] ?? '');
            foreach ($rule->getConfig()?->getData()['fields'] ?? [] as $name => $field) {
                foreach ($field['config']['options'] ?? [] as $option) {
                    self::assertNotEmpty($snippets['global']['sw-condition-generic'][$rule->getName()][$name]['options'][$option] ?? null, $name . '.' . $option);
                }
            }
        }
    }

    public function testReadyMadeRulesAreValid(): void
    {
        $rules = [];
        foreach (self::rules() as [$rule]) {
            $rules[$rule->getName()] = $rule;
        }
        $validator = Validation::createValidator();
        $readyMade = (new \ReflectionClassConstant(Migration1798405260CreateRules::class, 'RULES'))->getValue();

        foreach ($readyMade as $definition) {
            $conditions = array_merge(...$definition['alternatives']);
            $needsOrder = array_filter($conditions, static fn (array $condition) => $rules[$condition[0]] instanceof FlowRule);
            self::assertSame($needsOrder !== [], $definition['areas'] !== null);
            foreach ($conditions as [$type, $value]) {
                self::assertSame(array_keys($rules[$type]->getConstraints()), array_keys($value));
                foreach ($rules[$type]->getConstraints() as $field => $constraints) {
                    self::assertCount(0, $validator->validate($value[$field], $constraints), $type . '.' . $field);
                }
            }
        }
    }

    /**
     * @return iterable<string, array{Rule}>
     */
    public static function rules(): iterable
    {
        foreach (glob(__DIR__ . '/../../src/Rule/Condition/*Rule.php') ?: [] as $file) {
            $class = 'Aaix\\StripePayments\\Rule\\Condition\\' . basename($file, '.php');
            \assert(is_a($class, Rule::class, true));
            if (!(new \ReflectionClass($class))->isAbstract()) {
                yield basename($file, '.php') => [new $class()];
            }
        }
    }
}
