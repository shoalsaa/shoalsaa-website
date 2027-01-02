<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// Inventory snapshots: storage per report kind, diffing and the changes section.
final class SnapshotsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public static function inventory(): array
    {
        return [
            'site_url'   => 'http://localhost:8080',
            'wordpress'  => '7.1.5',
            'php'        => '8.4.27',
            'mysql'      => '8.4.11',
            'theme'      => [
                'name'           => 'Kadence Child',
                'version'        => '1.0.0',
                'parent_name'    => 'Kadence',
                'parent_version' => '1.2.10',
            ],
            'plugins'    => [
                'burst-statistics/burst.php' => ['name' => 'Burst Statistics', 'version' => '3.7.4', 'active' => true, 'auto_update' => true],
                'akismet/akismet.php'        => ['name' => 'Akismet Anti-spam', 'version' => '5.3', 'active' => false, 'auto_update' => false],
            ],
            'mu_plugins' => [
                'burst-rest-api-optimizer.php' => ['name' => 'Burst REST API Optimizer', 'version' => '1.2.0'],
            ],
            'updates'    => ['checked' => true, 'core' => [], 'plugins' => [], 'themes' => []],
        ];
    }

    public function test_identical_inventories_have_no_changes(): void
    {
        $this->assertSame([], ShoalsAA_Site_Report_Snapshots::diff(self::inventory(), self::inventory()));
    }

    public function test_reports_version_moves(): void
    {
        $new = self::inventory();
        $new['wordpress'] = '7.1.6';
        $new['plugins']['burst-statistics/burst.php']['version'] = '3.7.5';
        $new['mu_plugins']['burst-rest-api-optimizer.php']['version'] = '1.3.0';
        $new['theme']['parent_version'] = '1.2.11';

        $this->assertSame(
            [
                'WordPress 7.1.5 -> 7.1.6',
                'Parent theme Kadence 1.2.10 -> 1.2.11',
                'Burst Statistics 3.7.4 -> 3.7.5',
                'Burst REST API Optimizer 1.2.0 -> 1.3.0',
            ],
            ShoalsAA_Site_Report_Snapshots::diff(self::inventory(), $new)
        );
    }

    public function test_reports_plugins_added_removed_and_activation(): void
    {
        $new = self::inventory();
        unset($new['plugins']['akismet/akismet.php']);
        $new['plugins']['burst-statistics/burst.php']['active'] = false;
        $new['plugins']['post-smtp/postman-smtp.php'] = ['name' => 'Post SMTP', 'version' => '3.1', 'active' => true, 'auto_update' => false];
        $new['mu_plugins'] = [];

        $this->assertSame(
            [
                'Deactivated: Burst Statistics',
                'Added plugin: Post SMTP 3.1',
                'Removed plugin: Akismet Anti-spam 5.3',
                'Removed must-use plugin: Burst REST API Optimizer 1.2.0',
            ],
            ShoalsAA_Site_Report_Snapshots::diff(self::inventory(), $new)
        );
    }

    public function test_reports_theme_switch(): void
    {
        $new = self::inventory();
        $new['theme'] = ['name' => 'Twenty Twenty-Five', 'version' => '1.3', 'parent_name' => '', 'parent_version' => ''];

        $this->assertSame(
            ['Theme changed: Kadence Child 1.0.0 -> Twenty Twenty-Five 1.3'],
            ShoalsAA_Site_Report_Snapshots::diff(self::inventory(), $new)
        );
    }

    public function test_changes_section_without_snapshot_saves_baseline(): void
    {
        $lines = ShoalsAA_Site_Report_Snapshots::format_changes('monthly', null, null);

        $this->assertSame('CHANGES', $lines[0]);
        $this->assertStringContainsString('No earlier monthly snapshot was available', $lines[1]);
    }

    public function test_changes_section_lists_changes_since_snapshot(): void
    {
        $since = new DateTimeImmutable('2026-12-04 08:00', new DateTimeZone('America/Chicago'));

        $this->assertSame(
            ['CHANGES SINCE Friday 4 December 2026, 08:00 CST', '  WordPress 7.1.5 -> 7.1.6'],
            ShoalsAA_Site_Report_Snapshots::format_changes('daily', ['WordPress 7.1.5 -> 7.1.6'], $since)
        );
        $this->assertSame(
            ['CHANGES SINCE Friday 4 December 2026, 08:00 CST', 'None.'],
            ShoalsAA_Site_Report_Snapshots::format_changes('daily', [], $since)
        );
    }

    public function test_daily_and_monthly_use_separate_options(): void
    {
        $saved = [];
        Functions\when('update_option')->alias(function ($name, $value, $autoload) use (&$saved) {
            $saved[$name] = [$value, $autoload];
            return true;
        });

        ShoalsAA_Site_Report_Snapshots::save('daily', self::inventory(), 100);
        ShoalsAA_Site_Report_Snapshots::save('monthly', self::inventory(), 200);

        $this->assertSame(['shoalsaa_site_report_snapshot_daily', 'shoalsaa_site_report_snapshot_monthly'], array_keys($saved));
        $this->assertSame(100, $saved['shoalsaa_site_report_snapshot_daily'][0]['taken_at']);
        $this->assertSame(200, $saved['shoalsaa_site_report_snapshot_monthly'][0]['taken_at']);
        $this->assertFalse($saved['shoalsaa_site_report_snapshot_daily'][1]);
        $this->assertArrayNotHasKey('updates', $saved['shoalsaa_site_report_snapshot_daily'][0]['inventory']);
        $this->assertSame('http://localhost:8080', $saved['shoalsaa_site_report_snapshot_daily'][0]['site_url']);
    }

    public function test_snapshot_copied_from_another_site_starts_a_new_baseline(): void
    {
        $lines = ShoalsAA_Site_Report_Snapshots::format_changes('daily', null, null, 'https://www.shoalsaa.org');

        $this->assertSame(
            ['CHANGES', 'The saved daily snapshot came from https://www.shoalsaa.org (this site was copied from it); a new baseline has been saved.'],
            $lines
        );
    }

    public function test_manual_changes_section_does_not_claim_to_save_a_baseline(): void
    {
        $this->assertSame(
            'No earlier daily snapshot was available. The next scheduled daily report will save a new baseline.',
            ShoalsAA_Site_Report_Snapshots::format_changes('daily', null, null, '', true)[1]
        );
        $this->assertSame(
            'The saved monthly snapshot came from https://www.shoalsaa.org (this site was copied from it). The next scheduled monthly report will save a new baseline.',
            ShoalsAA_Site_Report_Snapshots::format_changes('monthly', null, null, 'https://www.shoalsaa.org', true)[1]
        );
    }

    public function test_get_fills_site_url_for_older_snapshots(): void
    {
        Functions\when('get_option')->justReturn(['taken_at' => 5, 'inventory' => ['site_url' => 'https://dev.shoalsaa.org']]);

        $this->assertSame('https://dev.shoalsaa.org', ShoalsAA_Site_Report_Snapshots::get('daily')['site_url']);
    }

    public function test_get_returns_null_for_missing_or_malformed_snapshot(): void
    {
        Functions\when('get_option')->justReturn(null);
        $this->assertNull(ShoalsAA_Site_Report_Snapshots::get('daily'));

        Functions\when('get_option')->justReturn(['taken_at' => 5]);
        $this->assertNull(ShoalsAA_Site_Report_Snapshots::get('monthly'));
    }
}
