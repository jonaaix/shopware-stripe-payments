<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TranslationTest extends TestCase
{
    private const RESOURCES = __DIR__ . '/../../src/Resources/';
    private const LANGUAGES = ['de-DE', 'es', 'fr', 'it', 'nl', 'pl'];

    #[DataProvider('files')]
    public function testHasEveryTextOfTheEnglishFile(string $pattern, string $language): void
    {
        $english = self::texts(\sprintf($pattern, 'en-GB'));
        $translated = self::texts(\sprintf($pattern, $language));

        self::assertEqualsCanonicalizing(array_keys($english), array_keys($translated));
        foreach ($english as $key => $text) {
            self::assertNotSame('', trim($translated[$key]), $key);
            self::assertSame(self::placeholders($text), self::placeholders($translated[$key]), $key);
            self::assertSame(substr_count($text, ' | '), substr_count($translated[$key], ' | '), $key);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function files(): iterable
    {
        foreach (['storefront' => 'snippet/aaix-stripe.%s.json', 'administration' => 'app/administration/src/snippet/%s.json'] as $area => $pattern) {
            foreach (self::LANGUAGES as $language) {
                yield $area . ' ' . $language => [$pattern, $language];
            }
        }
    }

    /**
     * @return array<string, string> by path
     */
    private static function texts(string $file): array
    {
        $snippets = json_decode((string) file_get_contents(self::RESOURCES . $file), true, 512, \JSON_THROW_ON_ERROR);
        $texts = [];
        $collect = static function (array $node, string $path) use (&$collect, &$texts): void {
            foreach ($node as $key => $value) {
                \is_array($value) ? $collect($value, $path . $key . '.') : $texts[$path . $key] = $value;
            }
        };
        $collect($snippets, '');

        return $texts;
    }

    /**
     * @return list<string>
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\w+\}/', $text, $matches);
        $placeholders = array_unique($matches[0]);
        sort($placeholders);

        return $placeholders;
    }
}
