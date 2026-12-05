<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// WPvivid backup status (design Appendix C.3): result mapping, warnings and the BACKUPS block.
final class BackupTest extends TestCase
{
    private const ID = 'wpvivid-ca43186db5238';

    // Sat 28 Nov 2026 18:04 UTC = 12:04 CST.
    private const START = 1795889082;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('wp_strip_all_tags')->alias(fn($text) => strip_tags($text));
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function chicago(): DateTimeZone
    {
        return new DateTimeZone('America/Chicago');
    }

    private function utc(string $time): int
    {
        return (new DateTimeImmutable($time, new DateTimeZone('UTC')))->getTimestamp();
    }

    private function message(string $str, array $extra = []): array
    {
        return ['id' => self::ID, 'status' => ['str' => $str, 'start_time' => self::START, 'timeout' => self::START + 46] + $extra];
    }

    private function interpret(array $overrides = []): array
    {
        return ShoalsAA_Site_Report_Backup::interpret($overrides + [
            'version'    => '0.9.140',
            'recurrence' => 'wpvivid_monthly',
            'next'       => $this->utc('2026-11-30 00:02'),
            'setting'    => ['enable' => true, 'backup' => ['backup_files' => 'files+db', 'local' => 1, 'remote' => 0]],
            'last'       => $this->message('completed'),
            'reports'    => [
                'wpvivid-older' => ['backup_time' => $this->utc('2026-11-13 14:50'), 'status' => 'Succeeded'],
            ],
            'labels'     => [],
            'now'        => $this->utc('2026-12-02 14:00'),
        ]);
    }

    public function test_enabled_schedule_and_succeeded_backup_match_the_design_layout(): void
    {
        $backup = $this->interpret();

        $this->assertFalse(ShoalsAA_Site_Report_Backup::failed($backup));
        $this->assertSame([], ShoalsAA_Site_Report_Backup::warnings($backup));
        $this->assertSame(
            [
                'BACKUPS (WPvivid 0.9.140)',
                '  Schedule        Enabled - Monthly (every 30 days), files + database, saved locally',
                '  Server time     Wed 2 Dec 2026 08:00 CST (14:00 UTC)',
                '  Last backup     Sat 28 Nov 2026 12:04 CST (18:04 UTC) - Succeeded',
                '  Next backup     Sun 29 Nov 2026 18:02 CST (30 Nov 00:02 UTC)',
            ],
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
    }

    public function test_error_is_failed_with_clean_text_and_last_successful(): void
    {
        $backup = $this->interpret(['last' => $this->message('error', ['error' => '<b>Get refresh token failed</b>'])]);
        $lines  = ShoalsAA_Site_Report_Backup::format($backup, $this->chicago());

        $this->assertTrue(ShoalsAA_Site_Report_Backup::failed($backup));
        $this->assertSame('FAILED - Get refresh token failed', $backup['last']['text']);
        $this->assertContains("  Last successful Fri 13 Nov 2026 08:50 CST (14:50 UTC) (from WPvivid's backup history)", $lines);
    }

    public function test_error_text_is_capped_at_300_characters(): void
    {
        $backup = $this->interpret(['last' => $this->message('error', ['error' => str_repeat('x', 400)])]);

        $this->assertSame(strlen('FAILED - ') + 300, strlen($backup['last']['text']));
    }

    public function test_cancel_is_failed(): void
    {
        $this->assertSame('FAILED - cancelled', $this->interpret(['last' => $this->message('cancel')])['last']['text']);
    }

    public function test_running_with_recent_activity_is_in_progress(): void
    {
        $backup = $this->interpret(['last' => $this->message('running'), 'now' => self::START + 600]);

        $this->assertSame('running', $backup['last']['result']);
        $this->assertFalse(ShoalsAA_Site_Report_Backup::failed($backup));
    }

    public function test_stalled_running_backup_is_failed(): void
    {
        $backup = $this->interpret(['last' => $this->message('running')]);
        $lines  = ShoalsAA_Site_Report_Backup::format($backup, $this->chicago());

        $this->assertTrue(ShoalsAA_Site_Report_Backup::failed($backup));
        $this->assertContains(
            '  Last backup     Sat 28 Nov 2026 12:04 CST (18:04 UTC) - FAILED - did not finish (no activity since Sat 28 Nov 2026 12:05 CST (18:05 UTC))',
            $lines
        );
    }

    public function test_history_entry_for_the_same_backup_settles_a_stale_running_message(): void
    {
        $backup = $this->interpret([
            'last'    => $this->message('running'),
            'reports' => [self::ID => ['backup_time' => self::START, 'status' => 'Succeeded']],
        ]);

        $this->assertSame('succeeded', $backup['last']['result']);
    }

    public function test_no_message_is_not_found(): void
    {
        $lines = ShoalsAA_Site_Report_Backup::format($this->interpret(['last' => []]), $this->chicago());

        $this->assertContains('  Last backup     Not found (WPvivid has no record of a backup)', $lines);
    }

    public function test_disabled_schedule_is_a_warning(): void
    {
        $backup = $this->interpret(['recurrence' => '', 'next' => null, 'setting' => ['enable' => false]]);
        $lines  = ShoalsAA_Site_Report_Backup::format($backup, $this->chicago());

        $this->assertSame(['WARNING: WPvivid backup schedule is disabled.'], ShoalsAA_Site_Report_Backup::warnings($backup));
        $this->assertContains('  Schedule        WARNING: Disabled', $lines);
        $this->assertContains('  Next backup     none (no backup is scheduled)', $lines);
    }

    public function test_switched_on_without_cron_event_is_a_warning(): void
    {
        $backup = $this->interpret(['recurrence' => '', 'next' => null]);

        $this->assertStringContainsString('no backup is queued in WP-Cron', ShoalsAA_Site_Report_Backup::warnings($backup)[0]);
    }

    public function test_wpvivid_not_active_is_a_warning(): void
    {
        $backup = ['available' => false, 'reason' => 'WPvivid is not active'];

        $this->assertFalse(ShoalsAA_Site_Report_Backup::failed($backup));
        $this->assertSame(['WARNING: backup status not checked: WPvivid is not active.'], ShoalsAA_Site_Report_Backup::warnings($backup));
        $this->assertSame(
            ['BACKUPS (WPvivid)', '  WARNING: not checked: WPvivid is not active.'],
            ShoalsAA_Site_Report_Backup::format($backup, $this->chicago())
        );
    }

    public function test_body_leaves_out_empty_sections(): void
    {
        $now  = new DateTimeImmutable('2026-12-05 08:00', $this->chicago());
        $body = ShoalsAA_Site_Report_Reports::build_body(
            'Daily inventory',
            'http://localhost:8080',
            $now,
            false,
            [['*** BACKUP FAILED ***'], [], ['INVENTORY']]
        );

        $this->assertSame(
            "Site: http://localhost:8080\nShoalsAA Site Report: Daily inventory\nGenerated: Saturday 5 December 2026, 08:00 CST\n\n*** BACKUP FAILED ***\n\nINVENTORY\n",
            $body
        );
    }
}
