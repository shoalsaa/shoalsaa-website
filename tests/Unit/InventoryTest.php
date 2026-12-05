<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/SnapshotsTest.php';

// Inventory and pending-updates sections of the reports.
final class InventoryTest extends TestCase
{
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
