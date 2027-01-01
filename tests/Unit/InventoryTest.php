<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/SnapshotsTest.php';

// Inventory and pending-updates sections of the reports.
final class InventoryTest extends TestCase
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

    // Collects an inventory of four plugins: a has WordPress auto-updates on,
    // b has only Burst's clock on, c has both, d has neither.
    private function collect_plugins(array $options, bool $burst_active = true): array
    {
        $options += [
            'auto_update_plugins'                   => ['a/a.php', 'c/c.php'],
            'burst_low_traffic_auto_update_plugins' => ['b/b.php', 'c/c.php'],
        ];
        $plugins = [];
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $plugins["$name/$name.php"] = ['Name' => $name, 'Version' => '1.0'];
        }
        $theme = new class {
            public function parent()
            {
                return false;
            }
            public function get($field)
            {
                return $field;
            }
        };
        $GLOBALS['wpdb'] = new class {
            public function db_version()
            {
                return '8.4.11';
            }
        };

        Functions\when('wp_get_theme')->justReturn($theme);
        Functions\when('get_plugins')->justReturn($plugins);
        Functions\when('get_mu_plugins')->justReturn([]);
        Functions\when('home_url')->justReturn('http://localhost:8080');
        Functions\when('get_bloginfo')->justReturn('7.1.5');
        Functions\when('get_site_transient')->justReturn(false);
        Functions\when('is_plugin_active')->alias(
            fn($file) => 'burst-statistics/burst.php' !== $file || $burst_active
        );
        Functions\when('get_option')->alias(fn($name, $default = false) => $options[$name] ?? $default);

        $lines = ShoalsAA_Site_Report_Inventory::format_inventory(ShoalsAA_Site_Report_Inventory::collect());

        return array_values(preg_grep('/auto-update/', $lines));
    }

    public function test_burst_clock_counts_as_auto_update_on(): void
    {
        $this->assertSame(
            [
                '  a 1.0 - active, auto-update on',
                '  b 1.0 - active, auto-update on (low-traffic)',
                '  c 1.0 - active, auto-update on (low-traffic)',
                '  d 1.0 - active, auto-update off',
            ],
            $this->collect_plugins([])
        );
    }

    public function test_burst_site_wide_schedule_replaces_the_clocks(): void
    {
        $this->assertSame(
            [
                '  a 1.0 - active, auto-update on (low-traffic)',
                '  b 1.0 - active, auto-update off',
                '  c 1.0 - active, auto-update on (low-traffic)',
                '  d 1.0 - active, auto-update off',
            ],
            $this->collect_plugins(['burst_options_settings' => ['plugin_update_scheduling' => true]])
        );
    }

    public function test_burst_list_is_ignored_when_burst_is_inactive(): void
    {
        $this->assertSame(
            [
                '  a 1.0 - active, auto-update on',
                '  b 1.0 - active, auto-update off',
                '  c 1.0 - active, auto-update on',
                '  d 1.0 - active, auto-update off',
            ],
            $this->collect_plugins([], false)
        );
    }

    public function test_unreadable_burst_options_are_ignored(): void
    {
        $lines = $this->collect_plugins(['burst_options_settings' => '', 'burst_low_traffic_auto_update_plugins' => '']);

        $this->assertSame('  a 1.0 - active, auto-update on', $lines[0]);
        $this->assertSame('  b 1.0 - active, auto-update off', $lines[1]);
    }

    public function test_inventory_section_lists_versions_theme_and_plugins(): void
    {
        $lines = ShoalsAA_Site_Report_Inventory::format_inventory(SnapshotsTest::inventory());

        $this->assertSame(
            [
                'INVENTORY',
                'WordPress 7.1.5',
                'PHP 8.4.27',
                'MySQL 8.4.11',
                'Theme: Kadence Child Version 1.0.0 using Kadence Version 1.2.10',
                '',
                'Plugins: 2 (1 active, 1 inactive)',
                '  Akismet Anti-spam 5.3 - inactive, auto-update off',
                '  Burst Statistics 3.7.4 - active, auto-update on',
                '',
                'Must-use plugins: 1',
                '  Burst REST API Optimizer 1.2.0',
            ],
            $lines
        );
    }

    public function test_inventory_section_omits_parent_and_empty_must_use(): void
    {
        $inventory = SnapshotsTest::inventory();
        $inventory['theme'] = ['name' => 'Twenty Twenty-Five', 'version' => '1.3', 'parent_name' => '', 'parent_version' => ''];
        $inventory['mu_plugins'] = [];

        $lines = ShoalsAA_Site_Report_Inventory::format_inventory($inventory);

        $this->assertContains('Theme: Twenty Twenty-Five Version 1.3', $lines);
        $this->assertNotContains('Must-use plugins: 0', $lines);
    }

    public function test_updates_unknown_when_wordpress_has_not_checked(): void
    {
        $lines = ShoalsAA_Site_Report_Inventory::format_updates(['checked' => false, 'core' => [], 'plugins' => [], 'themes' => []]);

        $this->assertSame('UPDATES PENDING', $lines[0]);
        $this->assertStringStartsWith('Not checked:', $lines[1]);
    }

    public function test_updates_none_pending(): void
    {
        $this->assertSame(
            ['UPDATES PENDING', 'None.'],
            ShoalsAA_Site_Report_Inventory::format_updates(['checked' => true, 'core' => [], 'plugins' => [], 'themes' => []])
        );
    }

    public function test_updates_list_core_plugins_and_themes(): void
    {
        $lines = ShoalsAA_Site_Report_Inventory::format_updates([
            'checked' => true,
            'core'    => ['7.1.6'],
            'plugins' => [
                'b/b.php' => ['name' => 'Burst Statistics', 'current' => '3.7.5', 'new' => '3.7.6'],
                'a/a.php' => ['name' => 'Akismet Anti-spam', 'current' => '5.3', 'new' => '5.4'],
            ],
            'themes'  => ['kadence' => ['name' => 'Kadence', 'current' => '1.2.10', 'new' => '1.2.11']],
        ]);

        $this->assertSame(
            [
                'UPDATES PENDING',
                'WordPress 7.1.6 is available.',
                'Plugins: 2',
                '  Akismet Anti-spam 5.3 -> 5.4',
                '  Burst Statistics 3.7.5 -> 3.7.6',
                'Themes: 1',
                '  Kadence 1.2.10 -> 1.2.11',
            ],
            $lines
        );
    }
}
