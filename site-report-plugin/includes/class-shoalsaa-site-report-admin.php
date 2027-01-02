<?php
/**
 * Admin page with the schedule and the manual report buttons.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tools → Site Report: shows when each report runs next and lets an
 * administrator send either report now (design §5).
 */
class ShoalsAA_Site_Report_Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'shoalsaa-site-report';

	/**
	 * Action name for the manual run form.
	 */
	const RUN_ACTION = 'shoalsaa_site_report_run';

	/**
	 * Capability needed to view the page and send reports.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Hooks the admin page and the form handler.
	 */
	public static function register_hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_' . self::RUN_ACTION, array( __CLASS__, 'handle_run' ) );
	}

	/**
	 * Adds the page under Tools.
	 */
	public static function add_page() {
		add_management_page(
			__( 'Site Report', 'shoalsaa-site-report' ),
			__( 'Site Report', 'shoalsaa-site-report' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Sends the requested report, then returns to the admin page.
	 */
	public static function handle_run() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to send site reports.', 'shoalsaa-site-report' ), 403 );
		}

		check_admin_referer( self::RUN_ACTION );

		$report = isset( $_POST['report'] ) ? sanitize_key( wp_unslash( $_POST['report'] ) ) : '';

		if ( 'daily' === $report ) {
			$sent = ShoalsAA_Site_Report_Reports::send_daily( true );
		} elseif ( 'monthly' === $report ) {
			$sent = ShoalsAA_Site_Report_Reports::send_monthly( true );
		} else {
			wp_die( esc_html__( 'Unknown report.', 'shoalsaa-site-report' ), 400 );
		}

		$args = array(
			'page'                     => self::PAGE_SLUG,
			'shoalsaa_site_report_run' => $report,
			'shoalsaa_site_report_ok'  => $sent ? '1' : '0',
		);

		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * Renders the admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$format = 'l j F Y, H:i T';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Site Report', 'shoalsaa-site-report' ); ?></h1>

			<?php self::render_notice(); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Site', 'shoalsaa-site-report' ); ?></th>
					<td><?php echo esc_html( home_url() ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Reports are sent to', 'shoalsaa-site-report' ); ?></th>
					<td><?php echo esc_html( ShoalsAA_Site_Report_Mailer::recipient() ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Next daily report', 'shoalsaa-site-report' ); ?></th>
					<td><?php echo esc_html( self::describe_next_run( ShoalsAA_Site_Report_Scheduler::DAILY_HOOK, $format ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Next Sunday check for the monthly report', 'shoalsaa-site-report' ); ?></th>
					<td><?php echo esc_html( self::describe_next_run( ShoalsAA_Site_Report_Scheduler::MONTHLY_HOOK, $format ) ); ?></td>
				</tr>
			</table>

			<p><?php esc_html_e( 'The monthly report runs only on the last Sunday of the month. Times use the site time zone. WP-Cron runs an event at the first site visit after it falls due, so a report can arrive late.', 'shoalsaa-site-report' ); ?></p>

			<h2><?php esc_html_e( 'Send a report now', 'shoalsaa-site-report' ); ?></h2>
			<p><?php esc_html_e( 'The report is emailed straight away and lists changes since the last scheduled report. The schedule and the next scheduled report are not affected.', 'shoalsaa-site-report' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::RUN_ACTION ); ?>">
				<?php wp_nonce_field( self::RUN_ACTION ); ?>
				<button type="submit" name="report" value="daily" class="button button-primary"><?php esc_html_e( 'Send daily report', 'shoalsaa-site-report' ); ?></button>
				<button type="submit" name="report" value="monthly" class="button"><?php esc_html_e( 'Send monthly report', 'shoalsaa-site-report' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * When a cron event runs next, as text.
	 *
	 * @param string $hook   Cron hook name.
	 * @param string $format Date format.
	 * @return string Local date and time, or a note that nothing is scheduled.
	 */
	private static function describe_next_run( $hook, $format ) {
		$timestamp = wp_next_scheduled( $hook );

		if ( ! $timestamp ) {
			return __( 'Not scheduled. Deactivate and reactivate the plugin to schedule it.', 'shoalsaa-site-report' );
		}

		$text = wp_date( $format, $timestamp );

		if ( ShoalsAA_Site_Report_Scheduler::MONTHLY_HOOK === $hook ) {
			$date = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() );

			if ( ShoalsAA_Site_Report_Scheduler::is_last_sunday_of_month( $date ) ) {
				$text .= ' ' . __( '(last Sunday: the monthly report will be sent)', 'shoalsaa-site-report' );
			} else {
				$text .= ' ' . __( '(not the last Sunday: no report that day)', 'shoalsaa-site-report' );
			}
		}

		return $text;
	}

	/**
	 * Shows the result of a manual run.
	 */
	private static function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only result flags set by handle_run().
		$report = isset( $_GET['shoalsaa_site_report_run'] ) ? sanitize_key( wp_unslash( $_GET['shoalsaa_site_report_run'] ) ) : '';
		$ok     = isset( $_GET['shoalsaa_site_report_ok'] ) ? sanitize_key( wp_unslash( $_GET['shoalsaa_site_report_ok'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! in_array( $report, array( 'daily', 'monthly' ), true ) ) {
			return;
		}

		$recipient = ShoalsAA_Site_Report_Mailer::recipient();
		$class     = ( '1' === $ok ) ? 'notice-success' : 'notice-error';

		if ( '1' === $ok ) {
			/* translators: %s: recipient email address. */
			$message = sprintf( __( 'Report sent to %s.', 'shoalsaa-site-report' ), $recipient );
		} else {
			/* translators: %s: recipient email address. */
			$message = sprintf( __( 'The report could not be sent to %s. Check the Post SMTP log.', 'shoalsaa-site-report' ), $recipient );
		}

		printf( '<div class="notice %1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
	}
}
