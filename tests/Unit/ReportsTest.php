<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// Report header and email sending, with WordPress functions mocked.
final class ReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('wp_parse_url')->alias('parse_url');
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_subject_names_report_and_origin_host(): void
    {
        $this->assertSame(
            '[Site Report] Daily inventory: dev.shoalsaa.org',
            ShoalsAA_Site_Report_Reports::build_subject('Daily inventory', 'https://dev.shoalsaa.org')
        );
        $this->assertSame(
            '[Site Report] Monthly status report: localhost',
            ShoalsAA_Site_Report_Reports::build_subject('Monthly status report', 'http://localhost:8080')
        );
    }

    public function test_body_starts_with_origin_site_url(): void
    {
        $now  = new DateTimeImmutable('2026-12-04 08:00', new DateTimeZone('America/Chicago'));
        $body = ShoalsAA_Site_Report_Reports::build_body('Daily inventory', 'http://localhost:8080', $now, false);
        $lines = explode("\n", $body);

        $this->assertSame('Site: http://localhost:8080', $lines[0]);
        $this->assertStringContainsString('Generated: Friday 4 December 2026, 08:00 CST', $body);
        $this->assertStringNotContainsString('manually', $body);
    }

    public function test_body_notes_a_manual_run(): void
    {
        $now  = new DateTimeImmutable('2026-12-04 08:00', new DateTimeZone('America/Chicago'));
        $body = ShoalsAA_Site_Report_Reports::build_body('Daily inventory', 'http://localhost:8080', $now, true);

        $this->assertStringContainsString('Started manually from the admin page.', $body);
    }

    public function test_recipient_defaults_to_webservant(): void
    {
        Functions\when('get_option')->justReturn('');
        Functions\when('is_email')->justReturn(false);

        $this->assertSame('webservant@shoalsaa.org', ShoalsAA_Site_Report_Mailer::recipient());
    }

    public function test_recipient_ignores_invalid_stored_address(): void
    {
        Functions\when('get_option')->justReturn('not-an-address');
        Functions\when('is_email')->justReturn(false);

        $this->assertSame('webservant@shoalsaa.org', ShoalsAA_Site_Report_Mailer::recipient());
    }

    public function test_recipient_uses_valid_stored_address(): void
    {
        Functions\when('get_option')->justReturn('reports@example.org');
        Functions\when('is_email')->returnArg();

        $this->assertSame('reports@example.org', ShoalsAA_Site_Report_Mailer::recipient());
    }

    public function test_send_mails_plain_text_to_recipient(): void
    {
        Functions\when('get_option')->justReturn('');
        Functions\when('is_email')->justReturn(false);
        Functions\expect('wp_mail')
            ->once()
            ->with(
                'webservant@shoalsaa.org',
                'Subject',
                "Body\n",
                ['Content-Type: text/plain; charset=UTF-8']
            )
            ->andReturn(true);

        $this->assertTrue(ShoalsAA_Site_Report_Mailer::send('Subject', "Body\n"));
    }
}
