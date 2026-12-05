<?php
/**
 * Builds and sends the daily and monthly reports.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Report assembly. Each report starts with the origin site URL and the time
 * it was generated. The monthly report then gives its reporting period.
 * Both continue with any alerts (a failed last backup, a disabled backup
 * schedule); the monthly report adds the Burst and Cloudflare usage; both
 * end with the inventory, the changes since that report's own snapshot, the
 * pending updates and the WPvivid backup status.
 */
class ShoalsAA_Site_Report_Reports {

	/**
	 * Builds and sends the daily inventory report.
	 *
	 * @param bool $manual Whether the report was started from the admin page.
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function send_daily( $manual = false ) {
		return self::send( 'daily', 'Daily inventory', $manual );
	}

	/**
	 * Builds and sends the monthly status report.
	 *
	 * @param bool $manual Whether the report was started from the admin page.
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function send_monthly( $manual = false ) {
		return self::send( 'monthly', 'Monthly status report', $manual );
	}

	/**
	 * Builds one report for this site and sends it. The report's snapshot is
	 * replaced only after the email is accepted, so a failed send does not
	 * lose the changes it should have reported. A manual run uses the same
	 * snapshot as the scheduled report (design §4). Only a scheduled monthly
	 * report moves the start of the next reporting period.
	 *
	 * @param string $kind   'daily' or 'monthly'.
	 * @param string $title  Report title.
	 * @param bool   $manual Whether the report was started from the admin page.
	 * @return bool Whether wp_mail accepted the message.
	 */
	private static function send( $kind, $title, $manual ) {
		$now       = ShoalsAA_Site_Report_Scheduler::now();
		$inventory = ShoalsAA_Site_Report_Inventory::collect();
		$snapshot  = ShoalsAA_Site_Report_Snapshots::get( $kind );
		$changes   = null;
		$since     = null;

		if ( null !== $snapshot ) {
			$changes = ShoalsAA_Site_Report_Snapshots::diff( $snapshot['inventory'], $inventory );
			$since   = ( new DateTimeImmutable( '@' . $snapshot['taken_at'] ) )->setTimezone( $now->getTimezone() );
		}

		$backup   = ShoalsAA_Site_Report_Backup::collect();
		$sections = array();

		if ( 'monthly' === $kind ) {
			$period     = ShoalsAA_Site_Report_Usage::period( $now, ShoalsAA_Site_Report_Usage::stored_period_start() );
			$sections[] = ShoalsAA_Site_Report_Usage::format_period( $period, $manual );
		}

		$sections[] = self::format_alerts( ShoalsAA_Site_Report_Backup::alerts( $backup ) );

		if ( 'monthly' === $kind ) {
			$burst      = $period['empty'] ? array() : ShoalsAA_Site_Report_Usage::collect_burst( $period );
			$cloudflare = $period['empty'] ? array() : ShoalsAA_Site_Report_Usage::collect_cloudflare( $period );
			$sections[] = ShoalsAA_Site_Report_Usage::format( $period, $burst, $cloudflare );
		}

		$sections[] = ShoalsAA_Site_Report_Inventory::format_inventory( $inventory );
		$sections[] = ShoalsAA_Site_Report_Snapshots::format_changes( $kind, $changes, $since );
		$sections[] = ShoalsAA_Site_Report_Inventory::format_updates( $inventory['updates'] );
		$sections[] = ShoalsAA_Site_Report_Backup::format( $backup, $now->getTimezone() );

		$site_url = $inventory['site_url'];
		$body     = self::build_body( $title, $site_url, $now, $manual, $sections );
		$sent     = ShoalsAA_Site_Report_Mailer::send( self::build_subject( $title, $site_url ), $body );

		if ( $sent ) {
			ShoalsAA_Site_Report_Snapshots::save( $kind, $inventory, $now->getTimestamp() );

			if ( 'monthly' === $kind && ! $manual ) {
				ShoalsAA_Site_Report_Usage::advance_period( $now );
			}
		}

		return $sent;
	}

	/**
	 * The alerts block, placed straight after the header so it is seen first.
	 *
	 * @param string[] $alerts One line per alert.
	 * @return string[] Lines of text; empty when there are no alerts.
	 */
	public static function format_alerts( array $alerts ) {
		if ( ! $alerts ) {
			return array();
		}

		$lines = array( '*** ATTENTION ***' );

		foreach ( $alerts as $alert ) {
			$lines[] = $alert;
		}

		return $lines;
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
	 * tell which site sent the report (design §1 and §6). Sections follow,
	 * separated by blank lines; empty sections are left out.
	 *
	 * @param string            $title    Report title.
	 * @param string            $site_url Origin site URL.
	 * @param DateTimeImmutable $now      Time the report was generated, in the site time zone.
	 * @param bool              $manual   Whether the report was started from the admin page.
	 * @param array             $sections Report sections, each a list of lines.
	 * @return string Email body.
	 */
	public static function build_body( $title, $site_url, DateTimeImmutable $now, $manual, array $sections = array() ) {
		$lines = array(
			'Site: ' . $site_url,
			'ShoalsAA Site Report: ' . $title,
			'Generated: ' . $now->format( 'l j F Y, H:i T' ),
		);

		if ( $manual ) {
			$lines[] = 'Started manually from the admin page.';
		}

		foreach ( $sections as $section ) {
			if ( ! $section ) {
				continue;
			}

			$lines[] = '';
			$lines   = array_merge( $lines, $section );
		}

		return implode( "\n", $lines ) . "\n";
	}
}
