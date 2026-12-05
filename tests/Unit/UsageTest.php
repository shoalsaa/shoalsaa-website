<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// Monthly usage: reporting period, Cloudflare response parsing and the usage section.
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

    private function period_of(string $now, string $stored): array
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at($now), $stored);

        return [$period['start']->format('Y-m-d H:i:s'), $period['end']->format('Y-m-d H:i:s'), $period['empty']];
    }

    public function test_first_run_starts_on_the_first_of_the_month(): void
    {
        $this->assertSame(
            ['2026-12-01 00:00:00', '2026-12-26 23:59:59', false],
            $this->period_of('2026-12-27 07:00', '')
        );
    }

    public function test_later_run_starts_on_the_previous_report_day(): void
    {
        $this->assertSame(
            ['2026-12-27 00:00:00', '2027-01-30 23:59:59', false],
            $this->period_of('2027-01-31 07:00', '2026-12-27')
        );
    }

    public function test_malformed_or_future_start_falls_back_to_the_first(): void
    {
        $this->assertSame('2026-12-01 00:00:00', $this->period_of('2026-12-27 07:00', 'nonsense')[0]);
        $this->assertSame('2026-12-01 00:00:00', $this->period_of('2026-12-27 07:00', '2027-03-01')[0]);
    }

    public function test_run_on_the_first_has_an_empty_period(): void
    {
        $this->assertTrue($this->period_of('2026-12-01 07:00', '')[2]);
    }

    public function test_advancing_stores_the_report_day(): void
    {
        Functions\expect('update_option')
            ->once()
            ->with('shoalsaa_site_report_period_start', '2026-12-27', false);

        ShoalsAA_Site_Report_Usage::advance_period($this->at('2026-12-27 07:00'));
        $this->addToAssertionCount(1);
    }

    public function test_parses_cloudflare_totals(): void
    {
        $result = ShoalsAA_Site_Report_Usage::parse_cloudflare(200, [
            'data'   => ['viewer' => ['zones' => [[
                'totals' => [[
                    'sum'  => ['requests' => 453350, 'cachedRequests' => 165790, 'bytes' => 4000000000, 'cachedBytes' => 1000000000, 'threats' => 23000, 'pageViews' => 90000],
                    'uniq' => ['uniques' => 22250],
                ]],
            ]]]],
            'errors' => null,
        ]);

        $this->assertTrue($result['available']);
        $this->assertSame(22250, $result['uniques']);
        $this->assertSame(453350, $result['requests']);
        $this->assertSame(23000, $result['threats']);
    }

    public function test_cloudflare_errors_are_not_checked(): void
    {
        $error = ShoalsAA_Site_Report_Usage::parse_cloudflare(200, ['data' => null, 'errors' => [['message' => 'not authorized for that account']]]);
        $this->assertFalse($error['available']);
        $this->assertSame('Cloudflare returned an error: not authorized for that account', $error['reason']);

        $this->assertSame('Cloudflare returned HTTP 403.', ShoalsAA_Site_Report_Usage::parse_cloudflare(403, ['data' => null])['reason']);
        $this->assertStringStartsWith('Cloudflare returned an unreadable', ShoalsAA_Site_Report_Usage::parse_cloudflare(502, null)['reason']);
        $this->assertStringContainsString('token permissions', ShoalsAA_Site_Report_Usage::parse_cloudflare(200, ['data' => ['viewer' => ['zones' => []]]])['reason']);
    }

    public function test_zone_without_traffic_rows_reports_zero(): void
    {
        $result = ShoalsAA_Site_Report_Usage::parse_cloudflare(200, ['data' => ['viewer' => ['zones' => [['totals' => []]]]]]);

        $this->assertTrue($result['available']);
        $this->assertSame(0, $result['requests']);
    }

    public function test_cloudflare_without_credentials_is_not_checked(): void
    {
        Functions\when('get_option')->justReturn(['cfZoneId' => 'abc', 'cloudflareAuth' => ['token' => '']]);
        Functions\expect('wp_remote_post')->never();

        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), '');
        $result = ShoalsAA_Site_Report_Usage::collect_cloudflare($period);

        $this->assertSame('App for Cloudflare has no stored Cloudflare credentials.', $result['reason']);
    }

    public function test_burst_not_active_is_not_checked(): void
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), '');

        $this->assertSame(
            'Burst Statistics is not active on this site.',
            ShoalsAA_Site_Report_Usage::collect_burst($period)['reason']
        );
    }

    public function test_usage_section(): void
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), '');
        $lines  = ShoalsAA_Site_Report_Usage::format(
            $period,
            ['available' => true, 'visitors' => 354, 'pageviews' => 1902, 'sessions' => 570, 'top_pages' => ['/meetings/' => 1329, '/' => 276]],
            ['available' => true, 'zone' => 'shoalsaa.org', 'uniques' => 22250, 'requests' => 453350, 'cached_requests' => 165790, 'bytes' => 4000000000, 'cached_bytes' => 1000000000, 'threats' => 23000, 'pageviews' => 0]
        );

        $this->assertSame(
            [
                'USAGE',
                'Burst Statistics:',
                '  Visitors: 354',
                '  Pageviews: 1,902',
                '  Sessions: 570',
                '  Top pages (pageviews):',
                '    1,329  /meetings/',
                '      276  /',
                '',
                'Cloudflare (1 Dec 2026 to 26 Dec 2026, whole days in UTC):',
                '  Cloudflare counts whole UTC days, so this is not exactly the reporting period: each day starts at 18:00 site time.',
                '  Zone: shoalsaa.org (all hostnames in the zone)',
                '  Unique visitors: 22,250',
                '  Total requests: 453,350',
                '  Cached requests: 165,790 (36.57%)',
                '  Data served: 4.00 GB',
                '  Data cached: 1.00 GB (25.00%)',
                '  Threats: 23,000',
            ],
            $lines
        );
    }

    public function test_usage_section_with_unavailable_sources(): void
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), '');
        $lines  = ShoalsAA_Site_Report_Usage::format(
            $period,
            ['available' => false, 'reason' => 'Burst Statistics is not active on this site.'],
            ['available' => false, 'reason' => 'Cloudflare returned HTTP 403.']
        );

        $this->assertContains('  Not checked: Burst Statistics is not active on this site.', $lines);
        $this->assertContains('  Not checked: Cloudflare returned HTTP 403.', $lines);
    }

    public function test_period_lines(): void
    {
        $period = ShoalsAA_Site_Report_Usage::period($this->at('2026-12-27 07:00'), '');

        $this->assertSame(
            ['Reporting period: Tuesday 1 December 2026 to Saturday 26 December 2026 (whole days, site time zone)'],
            ShoalsAA_Site_Report_Usage::format_period($period, false)
        );
        $this->assertCount(2, ShoalsAA_Site_Report_Usage::format_period($period, true));
    }
}
