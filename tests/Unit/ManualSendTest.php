<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// A report sent from the admin page must not change what the next scheduled
// report covers. Runs the real send path with options kept in an array.
final class ManualSendTest extends TestCase
{
    private array $options = [];
    private array $mails = [];
    private array $plugins = [];
    private bool $mail_ok = true;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->plugins = ['a/a.php' => ['Name' => 'Plugin A', 'Version' => '1.0']];
        $GLOBALS['wpdb'] = new class {
            public function db_version()
            {
                return '8.4.13';
            }
        };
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

        Functions\when('wp_timezone')->justReturn(new DateTimeZone('America/Chicago'));
        Functions\when('wp_parse_url')->alias('parse_url');
        Functions\when('wp_get_theme')->justReturn($theme);
        Functions\when('get_plugins')->alias(fn() => $this->plugins);
        Functions\when('get_mu_plugins')->justReturn([]);
        Functions\when('home_url')->justReturn('http://localhost:8080');
        Functions\when('get_bloginfo')->justReturn('7.2');
        Functions\when('get_site_transient')->justReturn(false);
        Functions\when('is_plugin_active')->alias(fn($file) => 'a/a.php' === $file);
        Functions\when('is_email')->justReturn(false);
        Functions\when('get_option')->alias(fn($name, $default = false) => $this->options[$name] ?? $default);
        Functions\when('update_option')->alias(function ($name, $value) {
            $this->options[$name] = $value;
            return true;
        });
        Functions\when('wp_mail')->alias(function ($to, $subject, $body) {
            $this->mails[] = $body;
            return $this->mail_ok;
        });
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
        Monkey\tearDown();
        parent::tearDown();
    }

    public static function kinds(): array
    {
        return ['daily' => ['daily'], 'monthly' => ['monthly']];
    }

    private function send(string $kind, bool $manual = false): string
    {
        $method = "send_$kind";
        ShoalsAA_Site_Report_Reports::$method($manual);

        return end($this->mails);
    }

    // Saves a baseline, then dates it back so it looks like an earlier run.
    private function baseline(string $kind): array
    {
        $this->send($kind);
        $this->options["shoalsaa_site_report_snapshot_$kind"]['taken_at'] =
            (new DateTimeImmutable('now', new DateTimeZone('America/Chicago')))->modify('-10 days')->getTimestamp();

        return $this->options;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function test_scheduled_report_still_lists_changes_after_manual_sends(string $kind): void
    {
        $before = $this->baseline($kind);
        $this->plugins['a/a.php']['Version'] = '1.1';

        $this->assertStringContainsString('Plugin A 1.0 -> 1.1', $this->send($kind, true));
        $this->assertStringContainsString('Plugin A 1.0 -> 1.1', $this->send($kind, true));
        $this->assertSame($before, $this->options);

        $this->assertStringContainsString('Plugin A 1.0 -> 1.1', $this->send($kind));
        $this->assertStringNotContainsString('Plugin A 1.0 -> 1.1', $this->send($kind));
    }

    public function test_manual_monthly_send_does_not_move_the_reporting_period(): void
    {
        $this->baseline('monthly');

        $manual    = preg_grep('/^Reporting period/', explode("\n", $this->send('monthly', true)));
        $scheduled = preg_grep('/^Reporting period/', explode("\n", $this->send('monthly')));

        $this->assertStringContainsString('(10 days', implode('', $manual));
        $this->assertSame(array_values($manual), array_values($scheduled));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function test_manual_send_without_a_baseline_saves_nothing(string $kind): void
    {
        $this->assertStringContainsString("The next scheduled $kind report will save a new baseline.", $this->send($kind, true));
        $this->assertSame([], $this->options);
    }

    public function test_failed_scheduled_send_keeps_the_baseline(): void
    {
        $before = $this->baseline('daily');
        $this->mail_ok = false;
        $this->send('daily');

        $this->assertSame($before, $this->options);
    }
}
