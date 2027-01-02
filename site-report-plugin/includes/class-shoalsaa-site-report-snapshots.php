<?php
/**
 * Stores the daily and monthly inventory snapshots and compares them.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Two snapshots, each in its own option (design §4): the daily report
 * compares against the daily snapshot and the monthly report against the
 * monthly one. Each scheduled report replaces only its own snapshot, so the
 * daily run never touches the monthly snapshot and the monthly report covers
 * the whole month. Manual reports read the snapshots but never replace them.
 *
 * A snapshot is an array: site_url (the site that saved it), taken_at
 * (Unix timestamp) and inventory (the inventory without pending updates).
 * A DreamHost import copies live's snapshots to test and dev, so a snapshot
 * whose site_url is not this site's is treated as missing (design C.5).
 */
class ShoalsAA_Site_Report_Snapshots {

	/**
	 * Option holding the daily snapshot.
	 */
	const DAILY_OPTION = 'shoalsaa_site_report_snapshot_daily';

	/**
	 * Option holding the monthly snapshot.
	 */
	const MONTHLY_OPTION = 'shoalsaa_site_report_snapshot_monthly';

	/**
	 * The stored snapshot of one kind.
	 *
	 * @param string $kind 'daily' or 'monthly'.
	 * @return array|null Snapshot, or null when there is none yet.
	 */
	public static function get( $kind ) {
		$snapshot = get_option( self::option( $kind ), null );

		if ( ! is_array( $snapshot ) || ! isset( $snapshot['taken_at'], $snapshot['inventory'] ) ) {
			return null;
		}

		if ( ! isset( $snapshot['site_url'] ) ) {
			$snapshot['site_url'] = isset( $snapshot['inventory']['site_url'] ) ? $snapshot['inventory']['site_url'] : '';
		}

		return $snapshot;
	}

	/**
	 * Replaces the snapshot of one kind. Not autoloaded: only the reports
	 * read it.
	 *
	 * @param string $kind      'daily' or 'monthly'.
	 * @param array  $inventory Inventory from ShoalsAA_Site_Report_Inventory::collect().
	 * @param int    $taken_at  Unix timestamp of the inventory.
	 */
	public static function save( $kind, array $inventory, $taken_at ) {
		unset( $inventory['updates'] );

		update_option(
			self::option( $kind ),
			array(
				'site_url'  => $inventory['site_url'],
				'taken_at'  => (int) $taken_at,
				'inventory' => $inventory,
			),
			false
		);
	}

	/**
	 * Option name for a snapshot kind.
	 *
	 * @param string $kind 'daily' or 'monthly'.
	 * @return string Option name.
	 */
	private static function option( $kind ) {
		return 'monthly' === $kind ? self::MONTHLY_OPTION : self::DAILY_OPTION;
	}

	/**
	 * What changed between two inventories: version moves, theme changes,
	 * and plugins added, removed, activated or deactivated.
	 *
	 * @param array $earlier Earlier inventory.
	 * @param array $current Current inventory.
	 * @return string[] One line per change; empty when nothing changed.
	 */
	public static function diff( array $earlier, array $current ) {
		$changes = array();

		foreach ( array(
			'wordpress' => 'WordPress',
			'php'       => 'PHP',
			'mysql'     => 'MySQL',
		) as $key => $label ) {
			if ( $earlier[ $key ] !== $current[ $key ] ) {
				$changes[] = sprintf( '%s %s -> %s', $label, $earlier[ $key ], $current[ $key ] );
			}
		}

		$old_theme = $earlier['theme'];
		$new_theme = $current['theme'];

		if ( $old_theme['name'] !== $new_theme['name'] ) {
			$changes[] = sprintf(
				'Theme changed: %s -> %s',
				ShoalsAA_Site_Report_Inventory::name_version( $old_theme['name'], $old_theme['version'] ),
				ShoalsAA_Site_Report_Inventory::name_version( $new_theme['name'], $new_theme['version'] )
			);
		} elseif ( $old_theme['version'] !== $new_theme['version'] ) {
			$changes[] = sprintf( 'Theme %s %s -> %s', $new_theme['name'], $old_theme['version'], $new_theme['version'] );
		}

		if ( '' !== $new_theme['parent_name'] && $old_theme['parent_name'] === $new_theme['parent_name']
			&& $old_theme['parent_version'] !== $new_theme['parent_version'] ) {
			$changes[] = sprintf(
				'Parent theme %s %s -> %s',
				$new_theme['parent_name'],
				$old_theme['parent_version'],
				$new_theme['parent_version']
			);
		}

		$changes = array_merge(
			$changes,
			self::diff_plugins( $earlier['plugins'], $current['plugins'], '' ),
			self::diff_plugins( $earlier['mu_plugins'], $current['mu_plugins'], 'must-use ' )
		);

		return $changes;
	}

	/**
	 * Changes in one plugin list.
	 *
	 * @param array  $earlier   Earlier plugins, keyed by plugin file.
	 * @param array  $current   Current plugins, keyed by plugin file.
	 * @param string $label Prefix for added/removed lines, such as 'must-use '.
	 * @return string[] One line per change.
	 */
	private static function diff_plugins( array $earlier, array $current, $label ) {
		$changes = array();

		foreach ( $current as $file => $plugin ) {
			$name = ShoalsAA_Site_Report_Inventory::name_version( $plugin['name'], $plugin['version'] );

			if ( ! isset( $earlier[ $file ] ) ) {
				$changes[] = sprintf( 'Added %splugin: %s', $label, $name );
				continue;
			}

			$previous = $earlier[ $file ];

			if ( $previous['version'] !== $plugin['version'] ) {
				$changes[] = sprintf( '%s %s -> %s', $plugin['name'], $previous['version'], $plugin['version'] );
			}

			if ( isset( $previous['active'], $plugin['active'] ) && $previous['active'] !== $plugin['active'] ) {
				$changes[] = sprintf( '%s %s', $plugin['active'] ? 'Activated:' : 'Deactivated:', $plugin['name'] );
			}
		}

		foreach ( $earlier as $file => $plugin ) {
			if ( ! isset( $current[ $file ] ) ) {
				$changes[] = sprintf(
					'Removed %splugin: %s',
					$label,
					ShoalsAA_Site_Report_Inventory::name_version( $plugin['name'], $plugin['version'] )
				);
			}
		}

		return $changes;
	}

	/**
	 * The changes section of a report.
	 *
	 * @param string                 $kind        'daily' or 'monthly'.
	 * @param string[]|null          $changes     Lines from diff(), or null when there was no usable earlier snapshot.
	 * @param DateTimeImmutable|null $since       When the earlier snapshot was taken, in the site time zone.
	 * @param string                 $copied_from Site URL of a snapshot copied from another site, or ''.
	 * @param bool                   $manual      Whether the report was started from the admin page, so no snapshot is saved.
	 * @return string[] Lines of text.
	 */
	public static function format_changes( $kind, $changes, $since, $copied_from = '', $manual = false ) {
		$next = sprintf( 'The next scheduled %s report will save a new baseline.', $kind );

		if ( '' !== $copied_from ) {
			return array(
				'CHANGES',
				$manual
					? sprintf( 'The saved %s snapshot came from %s (this site was copied from it). %s', $kind, $copied_from, $next )
					: sprintf( 'The saved %s snapshot came from %s (this site was copied from it); a new baseline has been saved.', $kind, $copied_from ),
			);
		}

		if ( null === $changes || null === $since ) {
			return array(
				'CHANGES',
				$manual
					? sprintf( 'No earlier %s snapshot was available. %s', $kind, $next )
					: sprintf( 'No earlier %s snapshot was available. This report saves the baseline for the next one.', $kind ),
			);
		}

		$lines = array( 'CHANGES SINCE ' . $since->format( 'l j F Y, H:i T' ) );

		if ( ! $changes ) {
			$lines[] = 'None.';
			return $lines;
		}

		foreach ( $changes as $change ) {
			$lines[] = '  ' . $change;
		}

		return $lines;
	}
}
