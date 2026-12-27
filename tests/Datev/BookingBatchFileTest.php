<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Datev;

use Aaix\StripePayments\Datev\BookingBatchFile;
use Aaix\StripePayments\Datev\BookingFactory;
use Aaix\StripePayments\Datev\CustomerAccountSource;
use Aaix\StripePayments\Datev\DatevException;
use Aaix\StripePayments\Datev\DatevProfile;
use Aaix\StripePayments\Datev\OpenItemNumber;
use Aaix\StripePayments\Payout\BookingMonth;
use Aaix\StripePayments\Payout\MonthlyPayouts;
use Aaix\StripePayments\Payout\OrderReferenceReader;
use Aaix\StripePayments\Payout\Payout;
use Aaix\StripePayments\Payout\PayoutStatement;
use Aaix\StripePayments\Tests\StripeSamples as Sample;
use Aaix\StripePayments\Transaction\Transaction;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingBatchFileTest extends TestCase
{
    private const PROFILE = [
        'consultantNumber' => 29098,
        'clientNumber' => 55003,
        'fiscalYearStartMonth' => 1,
        'accountNumberLength' => 4,
        'chartOfAccounts' => '03',
        'openItemNumber' => OpenItemNumber::Invoice,
        'customerAccountSource' => CustomerAccountSource::Collective,
        'customerAccount' => 10000,
        'balanceAccount' => 1365,
        'feeAccount' => 4970,
        'payoutAccount' => 1360,
        'otherAccount' => 1590,
    ];

    public function testBooksEveryOrderOfAPayoutAndClearsTheStripeAccount(): void
    {
        $rows = $this->rows($this->payout());

        self::assertSame([
            ['45,00', 'H', '1365', '10000', '2112', 'RE3', 'SP3 / RE3, Erstattung, Auszahlung 24.12.2026'],
            ['312,00', 'S', '1365', '10000', '2212', 'RE2', 'SP2 / RE2, Auszahlung 24.12.2026'],
            ['9,68', 'H', '1365', '4970', '2212', 'RE2', 'SP2 / RE2, Stripe-Gebühr, Auszahlung 24.12.2026'],
            ['148,90', 'S', '1365', '10000', '2212', 'RE1', 'SP1 / RE1, Auszahlung 24.12.2026'],
            ['2,48', 'H', '1365', '4970', '2212', 'RE1', 'SP1 / RE1, Stripe-Gebühr, Auszahlung 24.12.2026'],
            ['403,74', 'H', '1365', '1360', '2412', '', 'Stripe-Auszahlung 24.12.2026'],
        ], array_map(static fn (array $row) => [$row[0], $row[1], $row[6], $row[7], $row[9], $row[10], $row[13]], $rows));

        $balance = array_sum(array_map(static fn (array $row) => ($row[1] === 'S' ? 1 : -1) * (int) str_replace(',', '', $row[0]), $rows));
        self::assertSame(0, $balance);
    }

    #[DataProvider('openItemNumbers')]
    public function testCarriesOrderInvoiceAndPayoutInFieldsOfTheirOwn(OpenItemNumber $openItemNumber, string $expected): void
    {
        $row = $this->rows($this->payout(), ['openItemNumber' => $openItemNumber])[3];

        self::assertSame($expected, $row[10]);
        self::assertSame('SP1', $row[94]);
        self::assertSame('po_1', $row[120]);
        self::assertSame(
            ['Bestellnummer', 'SP1', 'Rechnungsnummer', 'RE1, RE1-old', 'Stripe-Auszahlung', 'po_1', 'Auszahlungsdatum', '24.12.2026', 'Stripe-Vorgang', 'pi_a'],
            \array_slice($row, 20, 10),
        );
    }

    /**
     * @return iterable<string, array{OpenItemNumber, string}>
     */
    public static function openItemNumbers(): iterable
    {
        yield 'invoice number' => [OpenItemNumber::Invoice, 'RE1'];
        yield 'order number' => [OpenItemNumber::Order, 'SP1'];
    }

    public function testFallsBackToTheOrderNumberWithoutAnInvoice(): void
    {
        $row = $this->rows($this->withoutPayout(Sample::transaction('d', '2026-12-22T10:00:00Z', 'charge', 1000, 0, 'SP4')))[0];

        self::assertSame('SP4', $row[10]);
        self::assertSame('SP4, ohne Auszahlung', $row[13]);
        self::assertSame('', $row[120]);
    }

    public function testParksAPaymentWithoutAnOrder(): void
    {
        $row = $this->rows($this->withoutPayout(Sample::transaction('x', '2026-12-22T10:00:00Z', 'charge', 1000, 0, 'Invoice "A"; paid')))[0];

        self::assertSame('1590', $row[7]);
        self::assertSame('Ohne Bestellung, ohne Auszahlung', $row[13]);
        self::assertSame(['Beschreibung', 'Invoice "A"; paid'], \array_slice($row, 22, 2));
    }

    #[DataProvider('customerNumbers')]
    public function testBooksOnTheAccountOfTheCustomer(string $order, string $expected): void
    {
        $transaction = Sample::transaction('d', '2026-12-22T10:00:00Z', 'charge', 1000, 0, $order);
        $row = $this->rows($this->withoutPayout($transaction), ['customerAccountSource' => CustomerAccountSource::CustomerNumber])[0];

        self::assertSame($expected, $row[7]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function customerNumbers(): iterable
    {
        yield 'fits' => ['SP1', '20001'];
        yield 'too long' => ['SP2', '10000'];
        yield 'a supplier account' => ['SP3', '10000'];
        yield 'not a number' => ['SP4', '10000'];
    }

    public function testBooksAroundMidnightInTheMonthOfTheTaxAdvisor(): void
    {
        self::assertTrue(BookingMonth::fromString('2027-01')->contains(new \DateTimeImmutable('2026-12-31T23:30:00Z')));
        self::assertFalse(BookingMonth::fromString('2026-12')->contains(new \DateTimeImmutable('2026-12-31T23:30:00Z')));
    }

    public function testLeavesOutOtherCurrencies(): void
    {
        self::assertSame([], $this->rows($this->withoutPayout(Sample::transaction('d', '2026-12-22T10:00:00Z', 'charge', 1000, 0, 'SP1', ['currency' => 'chf']))));
    }

    public function testFollowsTheFormatOfDatev(): void
    {
        $long = Sample::transaction('d', '2026-12-22T10:00:00Z', 'charge', 1000, 25, 'SP5');
        $content = $this->render($this->withoutPayout($long), ['fiscalYearStartMonth' => 7]);
        $lines = explode("\r\n", $content);

        self::assertSame(
            '"EXTF";700;21;"Buchungsstapel";13;20261227210000000;;"RE";"";"";29098;55003;20260701;4;20261201;20261231;"Stripe 2026-12";"";1;0;0;"EUR";;"";;;"03";;;"";""',
            $lines[0],
        );
        self::assertSame('', $lines[4]);
        self::assertStringContainsString("Geb\xFChr", $lines[3]);
        foreach (\array_slice($lines, 1, 3) as $line) {
            self::assertCount(125, str_getcsv($line, ';', '"', ''));
        }
        $row = str_getcsv(mb_convert_encoding($lines[3], 'UTF-8', 'Windows-1252'), ';', '"', '');
        self::assertSame(60, mb_strlen($row[13]));
        self::assertStringEndsWith(', Stripe-Gebühr, ohne Auszahlung', $row[13]);
        self::assertMatchesRegularExpression('/^[\w$&%*+\-\/]{0,36}$/', $row[10]);
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('invalidProfiles')]
    public function testRejectsWhatDatevWouldReject(array $changes): void
    {
        $this->expectException(DatevException::class);
        new DatevProfile(...[...self::PROFILE, ...$changes]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidProfiles(): iterable
    {
        yield 'consultant number' => [['consultantNumber' => 1000]];
        yield 'client number' => [['clientNumber' => 100000]];
        yield 'chart of accounts' => [['chartOfAccounts' => '99']];
        yield 'ledger account that is too long' => [['feeAccount' => 49700]];
        yield 'customer account that is too long' => [['customerAccount' => 100000]];
    }

    private function payout(): MonthlyPayouts
    {
        $transactions = self::transactions([
            Sample::transaction('a', '2026-12-22T10:00:00Z', 'charge', 14890, 248, 'SP1'),
            Sample::transaction('b', '2026-12-22T09:00:00Z', 'charge', 31200, 968, 'SP2'),
            Sample::transaction('c', '2026-12-21T09:00:00Z', 'refund', -4500, 0, 'SP3'),
        ]);

        return new MonthlyPayouts(
            BookingMonth::fromString('2026-12'),
            [new PayoutStatement(Payout::fromStripe(Sample::payout('po_1', '2026-12-24T01:00:00Z', 40374)), $transactions)],
            [...self::transactions([Sample::payoutTransaction('po_1', '2026-12-24T01:00:00Z', 40374)]), ...$transactions],
        );
    }

    /**
     * @param array<string, mixed> $transaction
     */
    private function withoutPayout(array $transaction): MonthlyPayouts
    {
        return new MonthlyPayouts(BookingMonth::fromString('2026-12'), [], self::transactions([$transaction]));
    }

    /**
     * @param list<array<string, mixed>> $transactions
     *
     * @return list<Transaction>
     */
    private static function transactions(array $transactions): array
    {
        return array_map(static function (array $balanceTransaction): Transaction {
            $transaction = Transaction::fromStripe($balanceTransaction);
            $order = (string) $transaction->description;

            return str_starts_with($order, 'SP') ? $transaction->withOrder(md5($order), $order === 'SP5' ? 'SP5 ' . str_repeat('x', 70) : $order) : $transaction;
        }, $transactions);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return list<list<string>>
     */
    private function rows(MonthlyPayouts $payouts, array $changes = []): array
    {
        $lines = \array_slice(explode("\r\n", mb_convert_encoding($this->render($payouts, $changes), 'UTF-8', 'Windows-1252')), 2, -1);

        return array_map(static fn (string $line) => str_getcsv($line, ';', '"', ''), $lines);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function render(MonthlyPayouts $payouts, array $changes): string
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllKeyValue')->willReturn([md5('SP1') => '20001', md5('SP2') => '1234567', md5('SP3') => '70001', md5('SP4') => 'K-1']);
        $connection->method('fetchAllAssociative')->willReturn([
            ['order_id' => md5('SP1'), 'document_number' => 'RE1'],
            ['order_id' => md5('SP1'), 'document_number' => 'RE1-old'],
            ['order_id' => md5('SP2'), 'document_number' => 'RE2'],
            ['order_id' => md5('SP3'), 'document_number' => 'RE3'],
        ]);
        $profile = new DatevProfile(...[...self::PROFILE, ...$changes]);

        return BookingBatchFile::render(
            (new BookingFactory(new OrderReferenceReader($connection)))->create($payouts, $profile),
            $profile,
            $payouts->month,
            new \DateTimeImmutable('2026-12-27T21:00:00Z'),
        );
    }
}
