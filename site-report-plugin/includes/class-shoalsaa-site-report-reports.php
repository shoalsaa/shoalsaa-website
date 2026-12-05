<?php
/**
 * Builds and sends the daily and monthly reports.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Report assembly. Each report starts with the origin site URL and the time
 * it was generated, followed by the inventory, the changes since that
 * report's own snapshot, and the pending updates. Backup status and usage
 * statistics are added in later versions.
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
	 * snapshot as the scheduled report (design §4).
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

		$sections = array(
			ShoalsAA_Site_Report_Inventory::format_inventory( $inventory ),
			ShoalsAA_Site_Report_Snapshots::format_changes( $kind, $changes, $since ),
			ShoalsAA_Site_Report_Inventory::format_updates( $inventory['updates'] ),
			self::not_yet_included( $kind ),
		);

		$site_url = $inventory['site_url'];
		$body     = self::build_body( $title, $site_url, $now, $manual, $sections );
		$sent     = ShoalsAA_Site_Report_Mailer::send( self::build_subject( $title, $site_url ), $body );

		if ( $sent ) {
			ShoalsAA_Site_Report_Snapshots::save( $kind, $inventory, $now->getTimestamp() );
		}

		return $sent;
	}

	/**
	 * Names the report sections still to be built, so their absence is not
	 * read as "nothing to report".
	 *
	 * @param string $kind 'daily' or 'monthly'.
	 * @return string[] Lines of text.
	 */
	public static function not_yet_included( $kind ) {
		$missing = 'monthly' === $kind
			? 'WPvivid backup status and the Burst and Cloudflare usage figures'
			: 'WPvivid backup status';

		return array(
			'NOT YET IN THIS REPORT',
			sprintf( '%s (plugin version %s; added in a later version).', $missing, SHOALSAA_SITE_REPORT_VERSION ),
		);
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
	 * separated by blank lines.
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
			$lines[] = '';
			$lines   = array_merge( $lines, $section );
		}

		return implode( "\n", $lines ) . "\n";
	}
}
