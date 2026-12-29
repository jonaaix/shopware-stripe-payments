<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Datev\Dispatch;

use Aaix\StripePayments\Datev\Dispatch\DispatchException;
use Aaix\StripePayments\Datev\Dispatch\DispatchInterval;
use Aaix\StripePayments\Datev\Dispatch\DispatchSchedule;
use Aaix\StripePayments\Payout\BookingPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DispatchScheduleTest extends TestCase
{
    private const SCHEDULE = [
        'isActive' => true,
        'recipients' => ['advisor@example.com'],
        'interval' => DispatchInterval::Monthly,
        'delayDays' => 5,
        'sendTime' => '08:00',
        'nextDay' => '2026-12-01',
    ];

    #[DataProvider('periods')]
    public function testSendsACompletedPeriodAfterTheDelay(DispatchInterval $interval, string $nextDay, string $lastDay, string $dueAt): void
    {
        $schedule = self::schedule(['interval' => $interval, 'nextDay' => $nextDay]);

        self::assertSame([$nextDay, $lastDay], [$schedule->nextPeriod()->firstDay(), $schedule->nextPeriod()->lastDay()]);
        self::assertSame($dueAt, $schedule->dueAt()->format(\DATE_ATOM));
    }

    /**
     * @return iterable<string, array{DispatchInterval, string, string, string}>
     */
    public static function periods(): iterable
    {
        yield 'a day' => [DispatchInterval::Daily, '2026-12-31', '2026-12-31', '2027-01-05T08:00:00+01:00'];
        yield 'a week across the turn of the year' => [DispatchInterval::Weekly, '2026-12-28', '2027-01-03', '2027-01-08T08:00:00+01:00'];
        yield 'a month' => [DispatchInterval::Monthly, '2026-12-01', '2026-12-31', '2027-01-05T08:00:00+01:00'];
        yield 'a leap month' => [DispatchInterval::Monthly, '2028-02-01', '2028-02-29', '2028-03-05T08:00:00+01:00'];
        yield 'a quarter' => [DispatchInterval::Quarterly, '2026-10-01', '2026-12-31', '2027-01-05T08:00:00+01:00'];
        yield 'the same clock time after the change to summer time' => [DispatchInterval::Monthly, '2027-03-01', '2027-03-31', '2027-04-05T08:00:00+02:00'];
        yield 'the rest of a week after a change from monthly' => [DispatchInterval::Weekly, '2027-01-01', '2027-01-03', '2027-01-08T08:00:00+01:00'];
        yield 'the rest of a quarter after a change from monthly' => [DispatchInterval::Quarterly, '2027-02-01', '2027-03-31', '2027-04-05T08:00:00+02:00'];
    }

    #[DataProvider('intervals')]
    public function testLeavesNoGapAndNoOverlapBetweenPeriods(DispatchInterval $interval): void
    {
        $schedule = self::schedule(['interval' => $interval, 'nextDay' => '2026-11-17']);
        for ($count = 0; $count < 100; ++$count) {
            $next = $schedule->afterNextPeriod();
            self::assertEquals($schedule->nextPeriod()->days->lastDay->modify('+1 day'), $next->nextPeriod()->days->firstDay);
            $schedule = $next;
        }
    }

    /**
     * @return iterable<string, array{DispatchInterval}>
     */
    public static function intervals(): iterable
    {
        foreach (DispatchInterval::cases() as $interval) {
            yield $interval->value => [$interval];
        }
    }

    public function testOffersPeriodsThatNoDispatchCoversYet(): void
    {
        $today = BookingPeriod::ofDays('2026-12-28', '2026-12-28')->days->firstDay;
        $labels = static fn (DispatchInterval $interval, ?string $firstOpenDay) => array_map(
            static fn (BookingPeriod $period) => $period->label(),
            $interval->selectablePeriods($today, $firstOpenDay),
        );

        $months = $labels(DispatchInterval::Monthly, null);
        self::assertSame(['2025-12', '2026-12', '2027-01'], [$months[0], $months[12], end($months)]);
        self::assertSame(['2026-12-10 - 2026-12-13', '2026-12-14 - 2026-12-20', '2026-12-21 - 2026-12-27', '2026-12-28 - 2027-01-03', '2027-01-04 - 2027-01-10'], $labels(DispatchInterval::Weekly, '2026-12-10'));
        self::assertSame(['2027-01'], $labels(DispatchInterval::Monthly, '2027-01-01'));
    }

    public function testSplitsAPeriodByMonth(): void
    {
        $labels = static fn (string $firstDay, string $lastDay) => array_map(static fn (BookingPeriod $month) => $month->label(), BookingPeriod::ofDays($firstDay, $lastDay)->byMonth());

        self::assertSame(['2026-10', '2026-11', '2026-12'], $labels('2026-10-01', '2026-12-31'));
        self::assertSame(['2026-12-28 - 2026-12-31', '2027-01-01 - 2027-01-03'], $labels('2026-12-28', '2027-01-03'));
        self::assertSame(['2026-12-28'], $labels('2026-12-28', '2026-12-28'));
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('invalidSchedules')]
    public function testRejectsAnInvalidSchedule(array $changes): void
    {
        $this->expectException(DispatchException::class);
        self::schedule($changes);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidSchedules(): iterable
    {
        yield 'no recipient' => [['recipients' => []]];
        yield 'not an address' => [['recipients' => ['advisor@example.com', 'advisor']]];
        yield 'not a text' => [['recipients' => [['advisor@example.com']]]];
        yield 'before the period has ended' => [['delayDays' => 0]];
        yield 'too late' => [['delayDays' => 61]];
        yield 'time' => [['sendTime' => '24:00']];
        yield 'day' => [['nextDay' => '2026-02-30']];
    }

    /**
     * @param array<string, mixed> $changes
     */
    private static function schedule(array $changes): DispatchSchedule
    {
        return new DispatchSchedule(...[...self::SCHEDULE, ...$changes]);
    }
}
