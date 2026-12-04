<?php
/**
 * Builds and sends the daily and monthly reports.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Report assembly. In version 0.1.0 each report holds only its header (the
 * origin site URL and the time it was generated), so that scheduling and
 * delivery can be tested before the report sections are built.
 */
class ShoalsAA_Site_Report_Reports {

	/**
	 * Builds and sends the daily inventory report.
	 *
	 * @param bool $manual Whether the report was started from the admin page.
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function send_daily( $manual = false ) {
		return self::send( 'Daily inventory', $manual );
	}

	/**
	 * Builds and sends the monthly status report.
	 *
	 * @param bool $manual Whether the report was started from the admin page.
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function send_monthly( $manual = false ) {
		return self::send( 'Monthly status report', $manual );
	}

	/**
	 * Builds one report for this site and sends it.
	 *
	 * @param string $title  Report title.
	 * @param bool   $manual Whether the report was started from the admin page.
	 * @return bool Whether wp_mail accepted the message.
	 */
	private static function send( $title, $manual ) {
		$site_url = home_url();
		$body     = self::build_body( $title, $site_url, ShoalsAA_Site_Report_Scheduler::now(), $manual );

		return ShoalsAA_Site_Report_Mailer::send( self::build_subject( $title, $site_url ), $body );
	}

	/**
	 * Subject line naming the report and the site that sent it.
	 *
	 * @param string $title    Report title.
	 * @param string $site_url Origin site URL.
	 * @return string Subject line.
	 */
	public static function build_subject( $title, $site_url ) {
		$host = wp_parse_url( $site_url, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			$host = $site_url;
		}

		return sprintf( '[Site Report] %s: %s', $title, $host );
	}

	/**
	 * Plain-text body. The origin site URL comes first, so the recipient can
	 * tell which site sent the report (design §1 and §6).
	 *
	 * @param string            $title    Report title.
	 * @param string            $site_url Origin site URL.
	 * @param DateTimeImmutable $now      Time the report was generated, in the site time zone.
	 * @param bool              $manual   Whether the report was started from the admin page.
	 * @return string Email body.
	 */
	public static function build_body( $title, $site_url, DateTimeImmutable $now, $manual ) {
		$lines = array(
			'Site: ' . $site_url,
			'ShoalsAA Site Report: ' . $title,
			'Generated: ' . $now->format( 'l j F Y, H:i T' ),
		);

		if ( $manual ) {
			$lines[] = 'Started manually from the admin page.';
		}

		$lines[] = '';
		$lines[] = 'The report sections are not built yet (plugin version ' . SHOALSAA_SITE_REPORT_VERSION . ').';
		$lines[] = 'This message confirms that scheduling and email delivery work.';

		return implode( "\n", $lines ) . "\n";
	}
}
