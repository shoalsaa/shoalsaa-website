<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Scheduling logic: local run times in the site time zone (America/Chicago on
// the district sites) and the last-Sunday check. Pure date logic, no
// WordPress functions needed.
final class SchedulerTest extends TestCase
{
    private static function chicago(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Chicago'));
    }

    private static function timestamp(string $time): int
    {
        return self::chicago($time)->getTimestamp();
    }

    public function test_daily_run_is_today_when_before_eight(): void
    {
        $now = self::chicago('2026-12-04 07:59');
        $this->assertSame(self::timestamp('2026-12-04 08:00'), ShoalsAA_Site_Report_Scheduler::next_daily_run($now));
    }

    public function test_daily_run_is_tomorrow_at_or_after_eight(): void
    {
        $this->assertSame(
            self::timestamp('2026-12-05 08:00'),
            ShoalsAA_Site_Report_Scheduler::next_daily_run(self::chicago('2026-12-04 08:00'))
        );
        $this->assertSame(
            self::timestamp('2026-12-05 08:00'),
            ShoalsAA_Site_Report_Scheduler::next_daily_run(self::chicago('2026-12-04 15:30'))
        );
    }

    public function test_daily_run_rolls_over_month_and_year(): void
    {
        $this->assertSame(
            self::timestamp('2027-01-01 08:00'),
            ShoalsAA_Site_Report_Scheduler::next_daily_run(self::chicago('2026-12-31 09:00'))
        );
    }

    public function test_daily_run_stays_at_eight_across_daylight_saving_changes(): void
    {
        // Daylight saving time starts 14 March 2027 and ends 7 November 2027.
        $spring = ShoalsAA_Site_Report_Scheduler::next_daily_run(self::chicago('2027-03-13 09:00'));
        $this->assertSame(self::timestamp('2027-03-14 08:00'), $spring);
        $this->assertSame('08:00 CDT', self::chicago('@' . $spring)->setTimezone(new DateTimeZone('America/Chicago'))->format('H:i T'));
        $this->assertSame(23 * 3600, $spring - self::timestamp('2027-03-13 08:00'));

        $autumn = ShoalsAA_Site_Report_Scheduler::next_daily_run(self::chicago('2027-11-06 09:00'));
        $this->assertSame(self::timestamp('2027-11-07 08:00'), $autumn);
        $this->assertSame(25 * 3600, $autumn - self::timestamp('2027-11-06 08:00'));
    }

    public function test_weekly_run_is_this_sunday_before_seven(): void
    {
        $this->assertSame(
            self::timestamp('2026-12-27 07:00'),
            ShoalsAA_Site_Report_Scheduler::next_weekly_run(self::chicago('2026-12-27 06:30'))
        );
    }

    public function test_weekly_run_is_next_sunday_from_sunday_at_or_after_seven(): void
    {
        $this->assertSame(
            self::timestamp('2027-01-03 07:00'),
            ShoalsAA_Site_Report_Scheduler::next_weekly_run(self::chicago('2026-12-27 07:00'))
        );
    }

    public function test_weekly_run_from_midweek_is_the_coming_sunday(): void
    {
        // Friday 4 December 2026 and Saturday 5 December 2026.
        $this->assertSame(
            self::timestamp('2026-12-06 07:00'),
            ShoalsAA_Site_Report_Scheduler::next_weekly_run(self::chicago('2026-12-04 10:00'))
        );
        $this->assertSame(
            self::timestamp('2026-12-06 07:00'),
            ShoalsAA_Site_Report_Scheduler::next_weekly_run(self::chicago('2026-12-05 23:59'))
        );
    }

    public function test_weekly_run_stays_at_seven_when_daylight_saving_starts(): void
    {
        $run = ShoalsAA_Site_Report_Scheduler::next_weekly_run(self::chicago('2027-03-10 12:00'));
        $this->assertSame(self::timestamp('2027-03-14 07:00'), $run);
    }

    public static function last_sunday_cases(): array
    {
        return [
            'first real run, 29 Nov 2026'  => ['2026-11-29', true],
            'earlier Sunday, 22 Nov 2026'  => ['2026-11-22', false],
            'last Sunday, 27 Dec 2026'     => ['2026-12-27', true],
            'last Sunday on 31st, Jan 2027' => ['2027-01-31', true],
            'last Sunday, Feb 2027'        => ['2027-02-28', true],
            'Saturday at month end'        => ['2027-07-31', false],
            'first Sunday, 6 Dec 2026'     => ['2026-12-06', false],
        ];
    }

    #[DataProvider('last_sunday_cases')]
    public function test_is_last_sunday_of_month(string $date, bool $expected): void
    {
        $this->assertSame($expected, ShoalsAA_Site_Report_Scheduler::is_last_sunday_of_month(self::chicago($date . ' 07:00')));
    }
}
