<?php

use PHPUnit\Framework\TestCase;

// WPvivid backup status: interpreting WPvivid's stored data, alerts and the report section.
final class BackupTest extends TestCase
{
    private const LAST_ID = 'wpvivid-ca43186db5238';

    // 28 November 2026 18:04 UTC = 12:04 CST.
    private const LAST_TIME = 1795889082;

    // Monday 30 November 2026 06:02 UTC = 00:02 CST.
    private const NEXT_TIME = 1796018520;

    private function enabled_schedule(): array
    {
        return ['enable' => true, 'recurrence' => 'wpvivid_monthly', 'next_start' => self::NEXT_TIME];
    }

    private function last_message(string $str): array
    {
        return ['id' => self::LAST_ID, 'status' => ['str' => $str, 'start_time' => self::LAST_TIME]];
    }

    private function backup_list(): array
    {
        return [self::LAST_ID => ['type' => 'Manual', 'create_time' => self::LAST_TIME]];
    }

    private function interpret(array $schedule, array $message, array $reports = []): array
    {
        return ShoalsAA_Site_Report_Backup::interpret(
            '0.9.140',
            $schedule,
            $message,
            $reports,
            $this->backup_list(),
            ['wpvivid_monthly' => 'Monthly']
        );
    }

    private function chicago(): DateTimeZone
    {
        return new DateTimeZone('America/Chicago');
    }

    public function test_enabled_schedule_with_succeeded_backup(): void
    {
        $backup = $this->interpret(
            $this->enabled_schedule(),
            $this->last_message('completed'),
            [self::LAST_ID => ['status' => 'Succeeded']]
        );

        $this->assertSame([], ShoalsAA_Site_Report_Backup::alerts($backup));
        $this->assertSame(
            [
                'BACKUP STATUS (WPvivid)',
                'WPvivid 0.9.140',
                'Schedule: Enabled, Monthly',
                'Next backup: Monday 30 November 2026, 00:02 CST',
                'Last backup: Saturday 28 November 2026, 12:04 CST (Manual)',
                'Last result: Succeeded',
                'Times are in the site time zone; the WPvivid page shows them in UTC.',
            ],
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
    }

    public function test_failed_backup_is_an_alert_and_shows_the_reason(): void
    {
        $backup = $this->interpret(
            $this->enabled_schedule(),
            $this->last_message('error'),
            [self::LAST_ID => ['status' => 'Failed, Get refresh token failed']]
        );

        $this->assertSame(
            ['LAST BACKUP FAILED. Check WPvivid Backup on this site.'],
            ShoalsAA_Site_Report_Backup::alerts($backup)
        );
        $this->assertContains(
            'Last result: FAILED (Failed, Get refresh token failed)',
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
    }

    public function test_disabled_schedule_is_a_warning(): void
    {
        $backup = $this->interpret(['enable' => false], $this->last_message('completed'));
        $lines  = ShoalsAA_Site_Report_Backup::format($backup, $this->chicago());

        $this->assertStringStartsWith('WARNING:', ShoalsAA_Site_Report_Backup::alerts($backup)[0]);
        $this->assertContains('Schedule: WARNING - Disabled', $lines);
        $this->assertContains('Next backup: none (schedule disabled)', $lines);
    }

    public function test_report_entry_settles_a_message_left_running(): void
    {
        // WPvivid's last message can stay "running" after the backup ends; its report entry has the result.
        $backup = $this->interpret(
            $this->enabled_schedule(),
            $this->last_message('running'),
            [self::LAST_ID => ['status' => 'Succeeded']]
        );

        $this->assertSame('succeeded', $backup['last']['result']);
    }

    public function test_unsettled_result_is_unknown_not_succeeded(): void
    {
        $backup = $this->interpret($this->enabled_schedule(), $this->last_message('running'));

        $this->assertContains(
            'Last result: unknown (WPvivid status: running)',
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
        $this->assertSame([], ShoalsAA_Site_Report_Backup::alerts($backup));
    }

    public function test_falls_back_to_newest_report_without_last_message(): void
    {
        $backup = $this->interpret(
            $this->enabled_schedule(),
            [],
            [
                'wpvivid-old' => ['backup_time' => self::LAST_TIME - 86400, 'status' => 'Succeeded'],
                'wpvivid-new' => ['backup_time' => self::LAST_TIME, 'status' => 'Canceled'],
            ]
        );

        $this->assertSame('wpvivid-new', $backup['last']['id']);
        $this->assertSame('failed', $backup['last']['result']);
        $this->assertSame('', $backup['last']['type']);
    }

    public function test_no_backup_recorded(): void
    {
        $backup = $this->interpret($this->enabled_schedule(), []);

        $this->assertNull($backup['last']);
        $this->assertContains(
            'Last backup: none recorded by WPvivid',
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
    }

    public function test_wpvivid_not_active_is_not_checked(): void
    {
        $backup = ['available' => false, 'reason' => 'WPvivid Backup is not active on this site.'];

        $this->assertSame([], ShoalsAA_Site_Report_Backup::alerts($backup));
        $this->assertSame(
            ['BACKUP STATUS (WPvivid)', 'Not checked: WPvivid Backup is not active on this site.'],
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
    }

    public function test_alerts_block_and_empty_sections_in_body(): void
    {
        $now  = new DateTimeImmutable('2026-12-05 08:00', $this->chicago());
        $body = ShoalsAA_Site_Report_Reports::build_body(
            'Daily inventory',
            'http://localhost:8080',
            $now,
            false,
            [ShoalsAA_Site_Report_Reports::format_alerts(['LAST BACKUP FAILED.']), [], ['INVENTORY']]
        );

        $this->assertSame(
            "Site: http://localhost:8080\nShoalsAA Site Report: Daily inventory\nGenerated: Saturday 5 December 2026, 08:00 CST\n\n*** ATTENTION ***\nLAST BACKUP FAILED.\n\nINVENTORY\n",
            $body
        );
        $this->assertSame([], ShoalsAA_Site_Report_Reports::format_alerts([]));
        $this->assertSame([], ShoalsAA_Site_Report_Reports::not_yet_included('daily'));
    }
}
