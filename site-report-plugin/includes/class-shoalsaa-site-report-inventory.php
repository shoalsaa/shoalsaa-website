<?php
/**
 * Collects the site inventory: versions, theme, plugins and pending updates.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the inventory from inside WordPress (design §4) and formats it as
 * plain text. Nothing here changes the site: pending updates are read from
 * the update check WordPress already stores, and the plugin never asks
 * WordPress.org for a new one.
 *
 * An inventory is an array:
 *
 *     site_url, and the core, PHP and MySQL versions (strings)
 *     theme       name, version, parent_name, parent_version
 *     plugins     plugin file => name, version, active, auto_update,
 *                 low_traffic (auto-updates confined to Burst's quiet window)
 *     mu_plugins  plugin file => name, version
 *     updates     checked (bool), core (list of versions),
 *                 plugins and themes (key => name, current, new)
 */
class ShoalsAA_Site_Report_Inventory {

	/**
	 * Burst Statistics' main plugin file.
	 */
	const BURST_FILE = 'burst-statistics/burst.php';

	/**
	 * Plugins that Burst Statistics auto-updates in its low-traffic window.
	 *
	 * Burst's clock icon on the Plugins screen turns auto-updates on without
	 * adding the plugin to WordPress's own list. Burst's site-wide schedule
	 * setting instead moves WordPress's whole list into the window, and the
	 * clock choices do not apply while it is on. Read from Burst 3.7.8
	 * (Plugin_Updates::get_managed_plugins()).
	 *
	 * @param array $auto_update Plugin files in WordPress's auto-update list.
	 * @return array Plugin files; empty when Burst is not active.
	 */
	public static function low_traffic_plugins( array $auto_update ) {
		if ( ! is_plugin_active( self::BURST_FILE ) ) {
			return array();
		}

		$settings = get_option( 'burst_options_settings', array() );

		if ( is_array( $settings ) && isset( $settings['plugin_update_scheduling'] )
			&& filter_var( $settings['plugin_update_scheduling'], FILTER_VALIDATE_BOOLEAN ) ) {
			return $auto_update;
		}

		$managed = get_option( 'burst_low_traffic_auto_update_plugins', array() );

		return is_array( $managed ) ? $managed : array();
	}

	/**
	 * A plugin's auto-update state as the report prints it.
	 *
	 * @param array $plugin Plugin from the inventory.
	 * @return string 'on', 'on (low-traffic)' or 'off'.
	 */
	private static function auto_update_label( array $plugin ) {
		if ( ! $plugin['auto_update'] ) {
			return 'off';
		}

		return empty( $plugin['low_traffic'] ) ? 'on' : 'on (low-traffic)';
	}

	/**
	 * Collects the current inventory of this site.
	 *
	 * @return array Inventory.
	 */
	public static function collect() {
		global $wpdb;

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$theme  = wp_get_theme();
		$parent = $theme->parent();

		$all_plugins = get_plugins();
		$auto_update = (array) get_option( 'auto_update_plugins', array() );
		$low_traffic = self::low_traffic_plugins( $auto_update );
		$plugins     = array();

		foreach ( $all_plugins as $file => $data ) {
			$plugins[ $file ] = array(
				'name'        => $data['Name'],
				'version'     => $data['Version'],
				'active'      => is_plugin_active( $file ),
				'auto_update' => in_array( $file, $auto_update, true ) || in_array( $file, $low_traffic, true ),
				'low_traffic' => in_array( $file, $low_traffic, true ),
			);
		}

		$mu_plugins = array();

		foreach ( get_mu_plugins() as $file => $data ) {
			$mu_plugins[ $file ] = array(
				'name'    => $data['Name'],
				'version' => $data['Version'],
			);
		}

		return array(
			'site_url'   => home_url(),
			'wordpress'  => get_bloginfo( 'version' ),
			'php'        => phpversion(),
			'mysql'      => $wpdb->db_version(),
			'theme'      => array(
				'name'           => $theme->get( 'Name' ),
				'version'        => $theme->get( 'Version' ),
				'parent_name'    => $parent ? $parent->get( 'Name' ) : '',
				'parent_version' => $parent ? $parent->get( 'Version' ) : '',
			),
			'plugins'    => $plugins,
			'mu_plugins' => $mu_plugins,
			'updates'    => self::collect_updates( $all_plugins ),
		);
	}

	/**
	 * Pending core, plugin and theme updates, from the update check
	 * WordPress last stored. When WordPress has not checked yet, 'checked'
	 * is false and the report says so instead of claiming nothing is pending.
	 *
	 * @param array $all_plugins Installed plugins, from get_plugins().
	 * @return array Pending updates.
	 */
	private static function collect_updates( array $all_plugins ) {
		$core_check   = get_site_transient( 'update_core' );
		$plugin_check = get_site_transient( 'update_plugins' );
		$theme_check  = get_site_transient( 'update_themes' );

		$updates = array(
			'checked' => is_object( $core_check ) && is_object( $plugin_check ) && is_object( $theme_check ),
			'core'    => array(),
			'plugins' => array(),
			'themes'  => array(),
		);

		if ( is_object( $core_check ) && ! empty( $core_check->updates ) ) {
			foreach ( $core_check->updates as $offer ) {
				if ( isset( $offer->response, $offer->current ) && 'upgrade' === $offer->response ) {
					$updates['core'][] = $offer->current;
				}
			}
			$updates['core'] = array_values( array_unique( $updates['core'] ) );
		}

		if ( is_object( $plugin_check ) && ! empty( $plugin_check->response ) ) {
			foreach ( $plugin_check->response as $file => $offer ) {
				$updates['plugins'][ $file ] = array(
					'name'    => isset( $all_plugins[ $file ] ) ? $all_plugins[ $file ]['Name'] : $file,
					'current' => isset( $all_plugins[ $file ] ) ? $all_plugins[ $file ]['Version'] : '',
					'new'     => isset( $offer->new_version ) ? $offer->new_version : '',
				);
			}
		}

		if ( is_object( $theme_check ) && ! empty( $theme_check->response ) ) {
			foreach ( $theme_check->response as $slug => $offer ) {
				$theme = wp_get_theme( $slug );

				$updates['themes'][ $slug ] = array(
					'name'    => $theme->exists() ? $theme->get( 'Name' ) : $slug,
					'current' => $theme->exists() ? $theme->get( 'Version' ) : '',
					'new'     => isset( $offer['new_version'] ) ? $offer['new_version'] : '',
				);
			}
		}

		return $updates;
	}

	/**
	 * The inventory section of a report.
	 *
	 * @param array $inventory Inventory from collect().
	 * @return string[] Lines of text.
	 */
	public static function format_inventory( array $inventory ) {
		$theme = $inventory['theme'];
		$line  = 'Theme: ' . self::theme_version( $theme['name'], $theme['version'] );

		// A child theme names its parent too, so parent updates show (design §4).
		if ( '' !== $theme['parent_name'] ) {
			$line .= ' using ' . self::theme_version( $theme['parent_name'], $theme['parent_version'] );
		}

		$lines = array(
			'INVENTORY',
			'WordPress ' . $inventory['wordpress'],
			'PHP ' . $inventory['php'],
			'MySQL ' . $inventory['mysql'],
			$line,
			'',
		);

		$plugins = $inventory['plugins'];
		$active  = count( array_filter( array_column( $plugins, 'active' ) ) );

		$lines[] = sprintf(
			'Plugins: %d (%d active, %d inactive)',
			count( $plugins ),
			$active,
			count( $plugins ) - $active
		);

		uasort( $plugins, array( __CLASS__, 'compare_names' ) );

		foreach ( $plugins as $plugin ) {
			$lines[] = sprintf(
				'  %s - %s, auto-update %s',
				self::name_version( $plugin['name'], $plugin['version'] ),
				$plugin['active'] ? 'active' : 'inactive',
				self::auto_update_label( $plugin )
			);
		}

		$mu_plugins = $inventory['mu_plugins'];

		if ( $mu_plugins ) {
			uasort( $mu_plugins, array( __CLASS__, 'compare_names' ) );
			$lines[] = '';
			$lines[] = 'Must-use plugins: ' . count( $mu_plugins );

			foreach ( $mu_plugins as $plugin ) {
				$lines[] = '  ' . self::name_version( $plugin['name'], $plugin['version'] );
			}
		}

		return $lines;
	}

	/**
	 * The updates-pending section of a report.
	 *
	 * @param array $updates The 'updates' part of an inventory.
	 * @return string[] Lines of text.
	 */
	public static function format_updates( array $updates ) {
		$lines = array( 'UPDATES PENDING' );

		if ( empty( $updates['checked'] ) ) {
			$lines[] = 'Not checked: WordPress has no stored update check yet, so pending updates are unknown.';
			return $lines;
		}

		if ( ! $updates['core'] && ! $updates['plugins'] && ! $updates['themes'] ) {
			$lines[] = 'None.';
			return $lines;
		}

		foreach ( $updates['core'] as $version ) {
			$lines[] = 'WordPress ' . $version . ' is available.';
		}

		foreach ( array(
			'plugins' => 'Plugins',
			'themes'  => 'Themes',
		) as $key => $label ) {
			if ( ! $updates[ $key ] ) {
				continue;
			}

			$items = $updates[ $key ];
			uasort( $items, array( __CLASS__, 'compare_names' ) );
			$lines[] = $label . ': ' . count( $items );

			foreach ( $items as $item ) {
				$lines[] = sprintf( '  %s %s -> %s', $item['name'], $item['current'], $item['new'] );
			}
		}

		return $lines;
	}

	/**
	 * A theme name with its version, as design §4 words it:
	 * "Kadence Child Version 1.0.0".
	 *
	 * @param string $name    Theme name.
	 * @param string $version Version, possibly empty.
	 * @return string Name and version.
	 */
	public static function theme_version( $name, $version ) {
		return '' === (string) $version ? $name : $name . ' Version ' . $version;
	}

	/**
	 * A name followed by its version, when there is one.
	 *
	 * @param string $name    Name.
	 * @param string $version Version, possibly empty.
	 * @return string Name and version.
	 */
	public static function name_version( $name, $version ) {
		return '' === (string) $version ? $name : $name . ' ' . $version;
	}

	/**
	 * Sort callback: case-insensitive order by name.
	 *
	 * @param array $a First item.
	 * @param array $b Second item.
	 * @return int Comparison result.
	 */
	public static function compare_names( $a, $b ) {
		return strcasecmp( $a['name'], $b['name'] );
	}
}
