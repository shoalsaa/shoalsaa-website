<?php
/**
 * WP-Cron scheduling for the daily and monthly reports.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schedules both reports at fixed local times in the site time zone.
 *
 * Each report is a single WP-Cron event that schedules its own next run,
 * worked out from the local clock. A fixed 24-hour or 7-day interval would
 * drift by an hour when daylight saving time starts or ends (design §5).
 * The monthly event fires every Sunday at 07:00 and the report runs only on
 * the last Sunday of the month.
 */
class ShoalsAA_Site_Report_Scheduler {

	/**
	 * Cron hook for the daily inventory report.
	 */
	const DAILY_HOOK = 'shoalsaa_site_report_daily';

	/**
	 * Cron hook for the Sunday check that runs the monthly report.
	 */
	const MONTHLY_HOOK = 'shoalsaa_site_report_monthly';

	/**
	 * Option holding the installed plugin version.
	 */
	const VERSION_OPTION = 'shoalsaa_site_report_version';

	/**
	 * Local hour of the daily report.
	 */
	const DAILY_HOUR = 8;

	/**
	 * Local hour of the Sunday monthly check.
	 */
	const MONTHLY_HOUR = 7;

	/**
	 * Hooks the cron handlers and the missing-event check.
	 */
	public static function register_hooks() {
		add_action( self::DAILY_HOOK, array( __CLASS__, 'handle_daily' ) );
		add_action( self::MONTHLY_HOOK, array( __CLASS__, 'handle_monthly' ) );
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Activation: records the plugin version and schedules both events.
	 */
	public static function activate() {
		update_option( self::VERSION_OPTION, SHOALSAA_SITE_REPORT_VERSION, false );
		self::ensure_scheduled();
	}

	/**
	 * Deactivation: removes the plugin's own cron events.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::DAILY_HOOK );
		wp_clear_scheduled_hook( self::MONTHLY_HOOK );
	}

	/**
	 * Schedules either event if it is missing, for example after a failed run.
	 */
	public static function ensure_scheduled() {
		$now = self::now();

		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			wp_schedule_single_event( self::next_daily_run( $now ), self::DAILY_HOOK );
		}

		if ( ! wp_next_scheduled( self::MONTHLY_HOOK ) ) {
			wp_schedule_single_event( self::next_weekly_run( $now ), self::MONTHLY_HOOK );
		}
	}

	/**
	 * Daily cron handler: schedules tomorrow's run, then sends the report.
	 *
	 * The next run is scheduled first, so a failing report cannot stop the
	 * schedule.
	 */
	public static function handle_daily() {
		wp_schedule_single_event( self::next_daily_run( self::now() ), self::DAILY_HOOK );
		ShoalsAA_Site_Report_Reports::send_daily();
	}

	/**
	 * Sunday cron handler: schedules next Sunday, then sends the monthly
	 * report if today is the last Sunday of the month.
	 */
	public static function handle_monthly() {
		$now = self::now();

		wp_schedule_single_event( self::next_weekly_run( $now ), self::MONTHLY_HOOK );

		if ( self::is_last_sunday_of_month( $now ) ) {
			ShoalsAA_Site_Report_Reports::send_monthly();
		}
	}

	/**
	 * Current time in the site time zone.
	 *
	 * @return DateTimeImmutable Now, in the WordPress time zone.
	 */
	public static function now() {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Next daily run: today at 08:00 local time if that is still ahead,
	 * otherwise tomorrow at 08:00.
	 *
	 * @param DateTimeImmutable $now Current time in the site time zone.
	 * @return int Unix timestamp of the next run.
	 */
	public static function next_daily_run( DateTimeImmutable $now ) {
		$run = $now->setTime( self::DAILY_HOUR, 0 );

		if ( $run <= $now ) {
			$run = $now->modify( '+1 day' )->setTime( self::DAILY_HOUR, 0 );
		}

		return $run->getTimestamp();
	}

	/**
	 * Next Sunday check: today at 07:00 local time if today is Sunday and that
	 * is still ahead, otherwise the following Sunday at 07:00.
	 *
	 * @param DateTimeImmutable $now Current time in the site time zone.
	 * @return int Unix timestamp of the next run.
	 */
	public static function next_weekly_run( DateTimeImmutable $now ) {
		$run = $now->setTime( self::MONTHLY_HOUR, 0 );

		if ( '0' !== $now->format( 'w' ) || $run <= $now ) {
			$run = $now->modify( 'next sunday' )->setTime( self::MONTHLY_HOUR, 0 );
		}

		return $run->getTimestamp();
	}

	/**
	 * Whether a date is the last Sunday of its month.
	 *
	 * @param DateTimeImmutable $date Date in the site time zone.
	 * @return bool True on the last Sunday of the month.
	 */
	public static function is_last_sunday_of_month( DateTimeImmutable $date ) {
		if ( '0' !== $date->format( 'w' ) ) {
			return false;
		}

		return $date->modify( '+7 days' )->format( 'n' ) !== $date->format( 'n' );
	}
}
