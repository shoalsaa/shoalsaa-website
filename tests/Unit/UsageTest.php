<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// Monthly usage (design Appendix C.1, C.2, C.4): reporting period, Cloudflare parsing and the usage sections.
final class UsageTest extends TestCase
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

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Chicago'));
    }

    private function period_of(string $now, ?string $previous): array
    {
        $period = ShoalsAA_Site_Report_Usage::period(
            $this->at($now),
            null === $previous ? null : $this->at($previous)->getTimestamp()
        );

        return [
            $period['start']->format('Y-m-d H:i:s'),
            $period['end']->format('Y-m-d H:i:s'),
            $period['run']->format('Y-m-d'),
            $period['days'],
            $period['empty'],
        ];
    }

    public function test_design_example_29_nov_to_26_dec(): void
    {
        $this->assertSame(
            ['2026-11-29 00:00:00', '2026-12-26 23:59:59', '2026-12-27', 28, false],
            $this->period_of('2026-12-27 07:00', '2026-11-29 07:00')
        );
    }

    public function test_first_run_starts_on_the_first_of_the_month(): void
    {
        $this->assertSame(
            ['2026-12-01 00:00:00', '2026-12-26 23:59:59', '2026-12-27', 26, false],
            $this->period_of('2026-12-27 07:00', null)
        );
    }

    public function test_second_run_on_the_same_day_has_an_empty_period(): void
    {
        $this->assertSame(0, $this->period_of('2026-12-27 09:00', '2026-12-27 07:00')[3]);
        $this->assertTrue($this->period_of('2026-12-27 09:00', '2026-12-27 07:00')[4]);
    }

    public function test_future_snapshot_falls_back_to_the_first(): void
    {
        $this->assertSame('2026-12-01 00:00:00', $this->period_of('2026-12-27 07:00', '2027-03-01 07:00')[0]);
    }

    private function cloudflare_response(int $days): array
    {
        $rows = [];

        for ($i = 0; $i < $days; $i++) {
            $rows[] = [
                'dimensions' => ['date' => sprintf('2026-12-%02d', $i + 1)],
                'uniq'       => ['uniques' => 1000],
                'sum'        => ['requests' => 1000, 'cachedRequests' => 250, 'bytes' => 1073741824, 'cachedBytes' => 268435456, 'threats' => 10, 'pageViews' => 300],
            ];
        }

        return ['data' => ['viewer' => ['zones' => [['totals' => [['uniq' => ['uniques' => 2500]]], 'days' => $rows]]]], 'errors' => null];
    }

    public function test_sums_days_and_takes_uniques_from_the_period_total(): void
    {
        $result = ShoalsAA_Site_Report_Usage::parse_cloudflare(200, $this->cloudflare_response(4));

        $this->assertTrue($result['available']);
        $this->assertSame(4, $result['days']);
        $this->assertSame(2500, $result['uniques']);
        $this->assertSame(4000, $result['requests']);
        $this->assertSame(4 * 1073741824, $result['bytes']);
        $this->assertSame(40, $result['threats']);
    }

    public function test_cloudflare_failures_are_not_checked_with_status_and_first_error(): void
    {
        $this->assertSame(
            'Cloudflare returned HTTP 403: Authentication error.',
            ShoalsAA_Site_Report_Usage::parse_cloudflare(403, ['errors' => [['message' => 'Authentication error']]])['reason']
        );
        $this->assertSame(
            'Cloudflare returned an error (HTTP 200): not authorized for that account',
            ShoalsAA_Site_Report_Usage::parse_cloudflare(200, ['data' => null, 'errors' => [['message' => 'not authorized for that account']]])['reason']
        );
        $this->assertStringContainsString('not JSON', ShoalsAA_Site_Report_Usage::parse_cloudflare(200, null)['reason']);
        $this->assertStringContainsString('Zone > Analytics > Read', ShoalsAA_Site_Report_Usage::parse_cloudflare(200, ['data' => ['viewer' => ['zones' => []]]])['reason']);
    }

    public function test_cloudflare_without_login_is_not_checked(): void
    {
        Functions\when('is_plugin_active')->justReturn(true);
        Functions\when('get_option')->justReturn(['cfZoneId' => 'abc', 'cloudflareAuth' => ['token' => '']]);
        Functions\expect('wp_remote_post')->never();

        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), null);

        $this->assertSame(
            'App for Cloudflare has no Cloudflare login saved.',
            ShoalsAA_Site_Report_Usage::collect_cloudflare($period)['reason']
        );
    }

    public function test_cloudflare_request_uses_bearer_token_and_exclusive_run_date(): void
    {
        Functions\when('is_plugin_active')->justReturn(true);
        Functions\when('get_option')->justReturn(['cfZoneId' => 'zone-1', 'cfZone' => 'shoalsaa.org', 'cloudflareAuth' => ['token' => 'secret']]);
        Functions\when('wp_json_encode')->alias('json_encode');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn(json_encode($this->cloudflare_response(2)));

        $sent = null;
        Functions\when('wp_remote_post')->alias(function ($url, $args) use (&$sent) {
            $sent = $args;
            return [];
        });

        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), $this->at('2026-11-29 07:00')->getTimestamp());
        $result = ShoalsAA_Site_Report_Usage::collect_cloudflare($period);
        $body   = json_decode($sent['body'], true);

        $this->assertSame('Bearer secret', $sent['headers']['Authorization']);
        $this->assertSame(20, $sent['timeout']);
        $this->assertSame(['zoneTag' => 'zone-1', 'since' => '2026-11-29', 'until' => '2026-12-27'], $body['variables']);
        $this->assertSame('shoalsaa.org', $result['zone']);
    }

    public function test_burst_not_active_is_not_checked(): void
    {
        Functions\when('get_plugins')->justReturn([]);
        Functions\when('is_plugin_active')->justReturn(false);

        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), null);

        $this->assertSame('Burst Statistics is not active on this site.', ShoalsAA_Site_Report_Usage::collect_burst($period)['reason']);
    }

    public function test_burst_interface_missing_is_not_checked_with_version(): void
    {
        Functions\when('get_plugins')->justReturn(['burst-statistics/burst.php' => ['Version' => '9.0.0']]);
        Functions\when('is_plugin_active')->justReturn(true);

        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), null);

        $this->assertSame(
            "Burst's statistics interface was not found (Burst 9.0.0).",
            ShoalsAA_Site_Report_Usage::collect_burst($period)['reason']
        );
    }

    public function test_usage_sections(): void
    {
        $period     = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), $this->at('2026-11-29 07:00')->getTimestamp());
        $cf         = ShoalsAA_Site_Report_Usage::parse_cloudflare(200, $this->cloudflare_response(24));
        $cf['zone'] = 'shoalsaa.org';

        [$burst, $cloudflare] = ShoalsAA_Site_Report_Usage::format(
            $period,
            ['available' => true, 'visitors' => 354, 'pageviews' => 1902, 'sessions' => 570, 'top_pages' => ['/meetings/' => 1329, '/' => 276]],
            $cf
        );

        $this->assertSame(
            [
                'BURST STATISTICS - 29 Nov 2026 to 26 Dec 2026',
                '  Visitors          354',
                '  Pageviews         1,902',
                '  Sessions          570',
                '  Top pages by pageviews:',
                '    1,329  /meetings/',
                '      276  /',
            ],
            $burst
        );
        $this->assertSame(
            [
                'CLOUDFLARE (zone shoalsaa.org, all hostnames) - 29 Nov 2026 to 26 Dec 2026, 24 of 28 days',
                '  Unique visitors   2,500',
                '  Total requests    24,000',
                '  Percent cached    25.00% (by data)',
                '  Data served       24.00 GB',
                '  Data cached       6.00 GB',
                '  Threats           240',
                '  Cloudflare returned 24 of 28 days; missing days are not filled in.',
                '  Cloudflare counts days midnight to midnight UTC (18:00 to 18:00 CST), so this is not exactly the reporting period.',
            ],
            $cloudflare
        );
    }

    public function test_usage_sections_with_unavailable_sources(): void
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), null);

        [$burst, $cloudflare] = ShoalsAA_Site_Report_Usage::format(
            $period,
            ['available' => false, 'reason' => 'Burst Statistics is not active on this site.'],
            ['available' => false, 'reason' => 'Cloudflare returned HTTP 403.']
        );

        $this->assertSame('  Not checked: Burst Statistics is not active on this site.', $burst[1]);
        $this->assertSame('  Not checked: Cloudflare returned HTTP 403.', $cloudflare[1]);
    }

    public function test_period_lines(): void
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), $this->at('2026-11-29 07:00')->getTimestamp());

        $this->assertSame(
            ['Reporting period: Sun 29 Nov 2026 to Sat 26 Dec 2026 (28 days, site time zone)'],
            ShoalsAA_Site_Report_Usage::format_period($period, false)
        );
        $this->assertStringContainsString('does not change the next scheduled', ShoalsAA_Site_Report_Usage::format_period($period, true)[1]);
    }
}
