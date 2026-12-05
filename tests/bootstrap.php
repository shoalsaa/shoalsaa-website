<?php
// Test bootstrap: loads Composer autoloading, Brain Monkey and the plugin's
// classes. WordPress functions are mocked with Brain Monkey, so no WordPress
// install is needed to run the unit suite. The main plugin file is not loaded:
// it registers hooks, which belong in Stage 1 testing.
require __DIR__ . '/../vendor/autoload.php';

// Plugin files exit unless ABSPATH is defined, as they do outside WordPress.
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

if (!defined('SHOALSAA_SITE_REPORT_VERSION')) {
    define('SHOALSAA_SITE_REPORT_VERSION', '0.4.0');
}

$includes = __DIR__ . '/../site-report-plugin/includes/';
require_once $includes . 'class-shoalsaa-site-report-scheduler.php';
require_once $includes . 'class-shoalsaa-site-report-mailer.php';
require_once $includes . 'class-shoalsaa-site-report-inventory.php';
require_once $includes . 'class-shoalsaa-site-report-snapshots.php';
require_once $includes . 'class-shoalsaa-site-report-backup.php';
require_once $includes . 'class-shoalsaa-site-report-usage.php';
require_once $includes . 'class-shoalsaa-site-report-reports.php';
