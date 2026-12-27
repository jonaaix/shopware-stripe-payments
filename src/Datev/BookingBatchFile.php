<?php declare(strict_types=1);

namespace Aaix\StripePayments\Datev;

use Aaix\StripePayments\Payout\BookingMonth;

final readonly class BookingBatchFile
{
    private const COLUMN_COUNT = 125;
    private const MAX_DETAILS = 8;
    private const DETAIL_LABEL_LENGTH = 20;
    private const DETAIL_LENGTH = 210;
    private const CHARSET = 'Windows-1252';

    /**
     * @param list<Booking> $bookings
     */
    public static function render(array $bookings, DatevProfile $profile, BookingMonth $month, \DateTimeImmutable $now): string
    {
        $lines = [self::header($profile, $month, $now), self::columns(), ...array_map(self::row(...), $bookings)];
        $content = implode('', array_map(static fn (array $fields) => implode(';', $fields) . "\r\n", $lines));

        return mb_convert_encoding($content, self::CHARSET, 'UTF-8');
    }

    /**
     * @return list<string>
     */
    private static function header(DatevProfile $profile, BookingMonth $month, \DateTimeImmutable $now): array
    {
        $period = $month->period;

        return [
            self::text('EXTF'), '700', '21', self::text('Buchungsstapel'), '13', $now->format('YmdHisv'), '',
            self::text('RE'), self::text(''), self::text(''),
            (string) $profile->consultantNumber, (string) $profile->clientNumber,
            $profile->fiscalYearStart($period->firstDay)->format('Ymd'), (string) $profile->accountNumberLength,
            $period->firstDay->format('Ymd'), $period->lastDay->format('Ymd'),
            self::text('Stripe ' . $month->value), self::text(''), '1', '0', '0', self::text('EUR'), '', self::text(''), '', '',
            self::text($profile->chartOfAccounts), '', '', self::text(''), self::text(''),
        ];
    }

    /**
     * @return list<string>
     */
    private static function row(Booking $booking): array
    {
        $fields = array_fill(1, self::COLUMN_COUNT, '');
        $fields[1] = number_format(abs($booking->amount) / 100, 2, ',', '');
        $fields[2] = self::text($booking->amount > 0 ? 'S' : 'H');
        $fields[3] = self::text('EUR');
        $fields[7] = (string) $booking->account;
        $fields[8] = (string) $booking->contraAccount;
        $fields[10] = $booking->day->format('dm');
        $fields[11] = self::text((string) preg_replace('/[^\w$&%*+\-\/]/', '', $booking->openItemNumber), 36);
        $fields[14] = self::text($booking->text, 60);
        $column = 21;
        foreach (\array_slice($booking->details, 0, self::MAX_DETAILS) as $label => $detail) {
            $fields[$column++] = self::text($label, self::DETAIL_LABEL_LENGTH);
            $fields[$column++] = self::text($detail, self::DETAIL_LENGTH);
        }
        $fields[95] = self::text($booking->orderNumber, 30);
        $fields[114] = '0';
        $fields[121] = self::text($booking->payoutRef, 50);

        return array_values($fields);
    }

    private static function text(string $value, int $length = 30): string
    {
        $printable = trim((string) preg_replace('/[[:cntrl:]]+/u', ' ', $value));

        return '"' . str_replace('"', '""', mb_substr($printable, 0, $length)) . '"';
    }

    /**
     * @return list<string>
     */
    private static function columns(): array
    {
        $pairs = static fn (string $name, string $separator, int $count) => array_merge(...array_map(
            static fn (int $number) => ["{$name}{$separator}Art {$number}", "{$name}{$separator}Inhalt {$number}"],
            range(1, $count),
        ));

        return [
            'Umsatz (ohne Soll/Haben-Kz)', 'Soll/Haben-Kennzeichen', 'WKZ Umsatz', 'Kurs', 'Basis-Umsatz', 'WKZ Basis-Umsatz', 'Konto',
            'Gegenkonto (ohne BU-Schlüssel)', 'BU-Schlüssel', 'Belegdatum', 'Belegfeld 1', 'Belegfeld 2', 'Skonto', 'Buchungstext',
            'Postensperre', 'Diverse Adressnummer', 'Geschäftspartnerbank', 'Sachverhalt', 'Zinssperre', 'Beleglink',
            ...$pairs('Beleginfo', ' - ', 8),
            'KOST1 - Kostenstelle', 'KOST2 - Kostenstelle', 'Kost-Menge', 'EU-Land u. UStID (Bestimmung)', 'EU-Steuersatz (Bestimmung)',
            'Abw. Versteuerungsart', 'Sachverhalt L+L', 'Funktionsergänzung L+L', 'BU 49 Hauptfunktionstyp', 'BU 49 Hauptfunktionsnummer',
            'BU 49 Funktionsergänzung',
            ...$pairs('Zusatzinformation', ' - ', 20),
            'Stück', 'Gewicht', 'Zahlweise', 'Forderungsart', 'Veranlagungsjahr', 'Zugeordnete Fälligkeit', 'Skontotyp', 'Auftragsnummer',
            'Buchungstyp', 'USt-Schlüssel (Anzahlungen)', 'EU-Land (Anzahlungen)', 'Sachverhalt L+L (Anzahlungen)', 'EU-Steuersatz (Anzahlungen)',
            'Erlöskonto (Anzahlungen)', 'Herkunft-Kz', 'Buchungs GUID', 'KOST-Datum', 'SEPA-Mandatsreferenz', 'Skontosperre',
            'Gesellschaftername', 'Beteiligtennummer', 'Identifikationsnummer', 'Zeichnernummer', 'Postensperre bis',
            'Bezeichnung SoBil-Sachverhalt', 'Kennzeichen SoBil-Buchung', 'Festschreibung', 'Leistungsdatum', 'Datum Zuord. Steuerperiode',
            'Fälligkeit', 'Generalumkehr (GU)', 'Steuersatz', 'Land', 'Abrechnungsreferenz', 'BVV-Position', 'EU-Land u. UStID (Ursprung)',
            'EU-Steuersatz (Ursprung)', 'Abw. Skontokonto',
        ];
    }
}
