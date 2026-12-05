<?php
/**
 * Removes the plugin's own options and cron events when it is deleted.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'shoalsaa_site_report_version' );
delete_option( 'shoalsaa_site_report_recipient' );
delete_option( 'shoalsaa_site_report_snapshot_daily' );
delete_option( 'shoalsaa_site_report_snapshot_monthly' );
delete_option( 'shoalsaa_site_report_period_start' );
wp_clear_scheduled_hook( 'shoalsaa_site_report_daily' );
wp_clear_scheduled_hook( 'shoalsaa_site_report_monthly' );
