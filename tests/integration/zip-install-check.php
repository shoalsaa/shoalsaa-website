<?php
/**
 * Installs the packaged plugin ZIP with WordPress's own upload installer.
 *
 * Runs inside the Docker WordPress container (CI does this; see
 * .github/workflows/ci.yml). It uses Plugin_Upgrader, the same code as
 * Plugins > Add Plugin > Upload Plugin, so a ZIP that passes here should
 * install on dev and live too. The copy goes to a temporary folder, not
 * wp-content/plugins, so the mounted plugin source is never touched, and
 * nothing is activated.
 *
 * Usage: php zip-install-check.php /tmp/shoalsaa-site-report.zip 0.5.0
 *
 * @package ShoalsAA_Site_Report
 */

// phpcs:ignoreFile -- test tool run from the command line, not plugin code.

$zip      = $argv[1] ?? '';
$expected = $argv[2] ?? '';

if ( ! is_file( $zip ) ) {
	fwrite( STDERR, "ZIP not found: $zip\n" );
	exit( 1 );
}

// docker/wp-config.php sets FS_METHOD to 'direct'.
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_PORT'] = '80';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

$target = sys_get_temp_dir() . '/zip-install-check';

// Send the install to $target instead of wp-content/plugins.
add_filter(
	'upgrader_package_options',
	static function ( $options ) use ( $target ) {
		$options['destination']       = $target;
		$options['clear_destination'] = true;
		return $options;
	}
);

if ( 'direct' !== get_filesystem_method() ) {
	fwrite( STDERR, "FAIL: needs FS_METHOD 'direct' (docker/wp-config.php)\n" );
	exit( 1 );
}

$skin      = new Automatic_Upgrader_Skin();
$upgrader  = new Plugin_Upgrader( $skin );
$installed = $upgrader->install( $zip );

foreach ( $skin->get_upgrade_messages() as $message ) {
	echo '  ' . html_entity_decode( wp_strip_all_tags( $message ) ) . "\n";
}

if ( true !== $installed ) {
	$error = is_wp_error( $installed ) ? $installed->get_error_message() : 'install returned ' . var_export( $installed, true );
	fwrite( STDERR, "FAIL: WordPress could not install the ZIP: $error\n" );
	exit( 1 );
}

$failures = array();

// The ZIP's top folder becomes wp-content/plugins/<folder>/ on a real site.
$folder = basename( untrailingslashit( $upgrader->result['source'] ) );
if ( 'shoalsaa-site-report' !== $folder ) {
	$failures[] = "top folder is '$folder', expected 'shoalsaa-site-report'";
}

$main = $target . '/shoalsaa-site-report.php';
if ( ! is_file( $main ) ) {
	$failures[] = 'shoalsaa-site-report.php is not at the top of the plugin folder';
} else {
	$data = get_plugin_data( $main, false, false );
	if ( 'ShoalsAA Site Report' !== $data['Name'] ) {
		$failures[] = "plugin name is '{$data['Name']}'";
	}
	if ( '' !== $expected && $expected !== $data['Version'] ) {
		$failures[] = "version is '{$data['Version']}', expected '$expected'";
	}
	echo "Installed: {$data['Name']} {$data['Version']} (folder $folder)\n";
}

foreach ( array( 'uninstall.php', 'readme.txt', 'includes' ) as $item ) {
	if ( ! file_exists( "$target/$item" ) ) {
		$failures[] = "$item is missing";
	}
}
foreach ( array( 'README.md', 'tests', 'vendor' ) as $item ) {
	if ( file_exists( "$target/$item" ) ) {
		$failures[] = "$item should not be in the ZIP";
	}
}

if ( $failures ) {
	fwrite( STDERR, 'FAIL: ' . implode( '; ', $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: the ZIP installs through WordPress's upload installer.\n";
