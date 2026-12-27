<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Payment;

use Aaix\StripePayments\Payment\MinorUnits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MinorUnitsTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testConvertsToTheUnitStripeExpects(float $amount, string $currency, int $expected): void
    {
        self::assertSame($expected, MinorUnits::fromAmount($amount, $currency));
    }

    /**
     * @return iterable<string, array{float, string, int}>
     */
    public static function amounts(): iterable
    {
        yield 'two decimals' => [330.23, 'EUR', 33023];
        yield 'float that is not exact' => [19.99, 'eur', 1999];
        yield 'float just below the cent' => [1.15 * 3, 'EUR', 345];
        yield 'no decimals' => [500.0, 'JPY', 500];
        yield 'three decimals end in zero' => [5.124, 'KWD', 5120];
        yield 'whole amounts only' => [1200.0, 'ISK', 120000];
    }

    public function testConvertsBack(): void
    {
        self::assertSame(330.23, MinorUnits::toAmount(33023, 'EUR'));
        self::assertSame(500.0, MinorUnits::toAmount(500, 'jpy'));
    }
}
