<?php
/**
 * Plugin Name:       ShoalsAA Site Report
 * Description:       Emails a daily inventory and a monthly status report for this site to the district webservant. Read-only: it changes nothing on the site.
 * Version:           0.4.0
 * Requires at least: 7.1
 * Requires PHP:      8.4
 * Author:            AA District 1 Web Committee
 * License:           MIT
 * Text Domain:       shoalsaa-site-report
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

define( 'SHOALSAA_SITE_REPORT_VERSION', '0.4.0' );
define( 'SHOALSAA_SITE_REPORT_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-shoalsaa-site-report-scheduler.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-mailer.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-inventory.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-snapshots.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-backup.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-usage.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-reports.php';
require_once __DIR__ . '/includes/class-shoalsaa-site-report-admin.php';

register_activation_hook( __FILE__, array( 'ShoalsAA_Site_Report_Scheduler', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ShoalsAA_Site_Report_Scheduler', 'deactivate' ) );

ShoalsAA_Site_Report_Scheduler::register_hooks();
ShoalsAA_Site_Report_Admin::register_hooks();
