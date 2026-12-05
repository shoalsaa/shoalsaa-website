<?php
/**
 * Reads the WPvivid backup schedule status.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * The WPvivid backup status, read as design Appendix C.3 sets out. The same
 * block appears in both reports. Backup archives are never opened,
 * validated or restored.
 *
 * - Schedule: the WP-Cron event wpvivid_main_schedule_event (WPvivid treats
 *   it as the truth) and the wpvivid_schedule_setting option.
 * - Last backup: the wpvivid_last_msg row of WPvivid's own table
 *   {base_prefix}wpvivid_options, read with a plain SELECT; older versions
 *   kept it in wp_options. WPvivid's own readers are never called: they can
 *   run CREATE TABLE, which design §7 rules out.
 * - History: the wpvivid_backup_reports option, for the last successful
 *   backup when the last one did not succeed.
 *
 * WPvivid's remote-storage and token options are never read.
 */
class ShoalsAA_Site_Report_Backup {

	/**
	 * WPvivid's main plugin file.
	 */
	const PLUGIN_FILE = 'wpvivid-backuprestore/wpvivid-backuprestore.php';

	/**
	 * WPvivid's scheduled-backup cron event.
	 */
	const CRON_EVENT = 'wpvivid_main_schedule_event';

	/**
	 * A running backup with no activity for this long is reported as failed.
	 */
	const STALLED_AFTER = 7200;

	/**
	 * Readable names for WPvivid's recurrence keys.
	 */
	const RECURRENCE_NAMES = array(
		'wpvivid_12hours'     => 'Every 12 hours',
		'wpvivid_daily'       => 'Daily',
		'wpvivid_weekly'      => 'Weekly',
		'wpvivid_fortnightly' => 'Fortnightly',
		'wpvivid_monthly'     => 'Monthly (every 30 days)',
	);

	/**
	 * Collects the backup status from WPvivid.
	 *
	 * @return array Backup status, as returned by interpret().
	 */
	public static function collect() {
		try {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( ! is_plugin_active( self::PLUGIN_FILE ) ) {
				return self::not_checked( 'WPvivid is not active' );
			}

			$plugins    = get_plugins();
			$version    = isset( $plugins[ self::PLUGIN_FILE ]['Version'] ) ? $plugins[ self::PLUGIN_FILE ]['Version'] : '';
			$recurrence = wp_get_schedule( self::CRON_EVENT );
			$next       = wp_next_scheduled( self::CRON_EVENT );
			$labels     = array();

			if ( is_string( $recurrence ) && ! isset( self::RECURRENCE_NAMES[ $recurrence ] ) ) {
				$schedules = wp_get_schedules();

				if ( isset( $schedules[ $recurrence ]['display'] ) ) {
					$labels[ $recurrence ] = $schedules[ $recurrence ]['display'];
				}
			}

			return self::interpret(
				array(
					'version'    => $version,
					'recurrence' => is_string( $recurrence ) ? $recurrence : '',
					'next'       => $next ? (int) $next : null,
					'setting'    => (array) get_option( 'wpvivid_schedule_setting', array() ),
					'last'       => self::read_last_message(),
					'reports'    => (array) get_option( 'wpvivid_backup_reports', array() ),
					'labels'     => $labels,
					'now'        => time(),
				)
			);
		} catch ( Throwable $error ) {
			return self::not_checked( 'reading WPvivid failed: ' . $error->getMessage() );
		}
	}

	/**
	 * WPvivid's last-backup message, from its own table, or from wp_options
	 * for older versions.
	 *
	 * @return array Message, or an empty array when WPvivid has none.
	 */
	private static function read_last_message() {
		global $wpdb;

		$table = $wpdb->base_prefix . 'wpvivid_options';
		$value = null;

		// Plain reads of another plugin's table: no WordPress API covers it, and caching would hide a new result.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$table}` WHERE option_name = %s LIMIT 1", 'wpvivid_last_msg' ) );
		}
		// phpcs:enable

		$message = null === $value ? get_option( 'wpvivid_last_msg', array() ) : maybe_unserialize( $value );

		return is_array( $message ) ? $message : array();
	}

	/**
	 * Turns WPvivid's stored data into the backup status.
	 *
	 * @param array $raw version, recurrence (cron key or ''), next (timestamp or null),
	 *                   setting, last (message), reports, labels (key => name), now (timestamp).
	 * @return array Backup status.
	 */
	public static function interpret( array $raw ) {
		$setting = $raw['setting'];
		$enabled = '' !== $raw['recurrence'];

		return array(
			'available'       => true,
			'version'         => (string) $raw['version'],
			'enabled'         => $enabled,
			'switched_on'     => ! empty( $setting['enable'] ),
			'recurrence'      => self::recurrence_name( $raw['recurrence'], $raw['labels'] ),
			'what'            => self::describe_backup( isset( $setting['backup'] ) && is_array( $setting['backup'] ) ? $setting['backup'] : array() ),
			'next'            => $enabled ? $raw['next'] : null,
			'now'             => (int) $raw['now'],
			'last'            => self::last_backup( $raw['last'], $raw['reports'], (int) $raw['now'] ),
			'last_successful' => self::last_successful( $raw['reports'] ),
		);
	}

	/**
	 * Readable recurrence.
	 *
	 * @param string $key    Cron recurrence key, or '' when there is no event.
	 * @param array  $labels Key => display name from wp_get_schedules().
	 * @return string Name.
	 */
	private static function recurrence_name( $key, array $labels ) {
		if ( '' === $key ) {
			return '';
		}

		if ( isset( self::RECURRENCE_NAMES[ $key ] ) ) {
			return self::RECURRENCE_NAMES[ $key ];
		}

		return isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
	}

	/**
	 * What the scheduled backup contains and where it goes.
	 *
	 * @param array $backup The 'backup' part of wpvivid_schedule_setting.
	 * @return string Description, or '' when unknown.
	 */
	private static function describe_backup( array $backup ) {
		$parts = array();
		$files = array(
			'files+db' => 'files + database',
			'db'       => 'database only',
			'files'    => 'files only',
		);

		if ( isset( $backup['backup_files'], $files[ $backup['backup_files'] ] ) ) {
			$parts[] = $files[ $backup['backup_files'] ];
		}

		if ( ! empty( $backup['remote'] ) ) {
			$parts[] = 'sent to remote storage';
		} elseif ( ! empty( $backup['local'] ) ) {
			$parts[] = 'saved locally';
		}

		return implode( ', ', $parts );
	}

	/**
	 * The last backup and its result (design C.3, "Last-result mapping").
	 *
	 * One addition to that table: when WPvivid's backup history holds an
	 * entry for the same backup, written when the backup ended, its result
	 * is used. A message can stay "running" after the backup has finished.
	 *
	 * @param array $message WPvivid's last-backup message.
	 * @param array $reports The wpvivid_backup_reports option.
	 * @param int   $now     Current Unix time.
	 * @return array|null id, time, result ('succeeded', 'failed', 'running'), text; null when there is no message.
	 */
	private static function last_backup( array $message, array $reports, $now ) {
		if ( empty( $message['id'] ) ) {
			return null;
		}

		$id       = (string) $message['id'];
		$status   = isset( $message['status'] ) && is_array( $message['status'] ) ? $message['status'] : array();
		$str      = isset( $status['str'] ) ? (string) $status['str'] : '';
		$time     = isset( $status['start_time'] ) ? (int) $status['start_time'] : 0;
		$activity = isset( $status['timeout'] ) ? (int) $status['timeout'] : $time;
		$history  = isset( $reports[ $id ]['status'] ) && is_string( $reports[ $id ]['status'] ) ? $reports[ $id ]['status'] : '';
		$last     = array(
			'id'       => $id,
			'time'     => $time > 0 ? $time : null,
			'activity' => $activity > 0 ? $activity : null,
		);

		if ( 'completed' === $str || 0 === strpos( $history, 'Succeeded' ) ) {
			return $last + array(
				'result' => 'succeeded',
				'text'   => 'Succeeded',
			);
		}

		if ( 'error' === $str || 0 === strpos( $history, 'Failed' ) ) {
			$error = isset( $status['error'] ) && is_string( $status['error'] ) && '' !== $status['error']
				? $status['error']
				: preg_replace( '/^Failed,?\s*/', '', $history );

			return $last + array(
				'result' => 'failed',
				'text'   => 'FAILED - ' . self::clean_error( $error ),
			);
		}

		if ( 'cancel' === $str || 0 === strpos( $history, 'Canceled' ) ) {
			return $last + array(
				'result' => 'failed',
				'text'   => 'FAILED - cancelled',
			);
		}

		if ( 'running' === $str && null !== $last['activity'] && $now - $last['activity'] < self::STALLED_AFTER ) {
			return $last + array(
				'result' => 'running',
				'text'   => 'In progress',
			);
		}

		return $last + array(
			'result' => 'failed',
			'text'   => 'FAILED - did not finish',
		);
	}

	/**
	 * Error text for the report: tags stripped, at most 300 characters.
	 *
	 * @param string $error Error text from WPvivid.
	 * @return string Clean text.
	 */
	private static function clean_error( $error ) {
		$error = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $error ) ) );

		if ( '' === $error ) {
			return 'no reason recorded';
		}

		return strlen( $error ) > 300 ? substr( $error, 0, 297 ) . '...' : $error;
	}

	/**
	 * Time of the most recent successful backup in WPvivid's history.
	 *
	 * @param array $reports The wpvivid_backup_reports option.
	 * @return int|null Unix time, or null when none is on record.
	 */
	private static function last_successful( array $reports ) {
		$latest = null;

		foreach ( $reports as $report ) {
			if ( isset( $report['status'], $report['backup_time'] ) && 0 === strpos( (string) $report['status'], 'Succeeded' )
				&& ( null === $latest || (int) $report['backup_time'] > $latest ) ) {
				$latest = (int) $report['backup_time'];
			}
		}

		return $latest;
	}

	/**
	 * Whether the last backup failed. A failure goes at the very top of the
	 * daily report (design C.3).
	 *
	 * @param array $backup Backup status.
	 * @return bool Whether the last backup failed.
	 */
	public static function failed( array $backup ) {
		return ! empty( $backup['available'] ) && null !== $backup['last'] && 'failed' === $backup['last']['result'];
	}

	/**
	 * WARNING lines for the top of both reports.
	 *
	 * @param array $backup Backup status.
	 * @return string[] One line per warning.
	 */
	public static function warnings( array $backup ) {
		if ( empty( $backup['available'] ) ) {
			return array( 'WARNING: backup status not checked: ' . $backup['reason'] . '.' );
		}

		if ( $backup['enabled'] ) {
			return array();
		}

		if ( $backup['switched_on'] ) {
			return array( 'WARNING: the WPvivid schedule is switched on in WPvivid but no backup is queued in WP-Cron; backups will not run.' );
		}

		return array( 'WARNING: WPvivid backup schedule is disabled.' );
	}

	/**
	 * The backup block, identical in both reports.
	 *
	 * @param array        $backup   Backup status.
	 * @param DateTimeZone $timezone Site time zone.
	 * @return string[] Lines of text.
	 */
	public static function format( array $backup, DateTimeZone $timezone ) {
		if ( empty( $backup['available'] ) ) {
			return array(
				'BACKUPS (WPvivid)',
				'  WARNING: not checked: ' . $backup['reason'] . '.',
			);
		}

		$lines = array( 'BACKUPS (WPvivid' . ( '' !== $backup['version'] ? ' ' . $backup['version'] : '' ) . ')' );

		if ( $backup['enabled'] ) {
			$schedule = 'Enabled - ' . $backup['recurrence'] . ( '' !== $backup['what'] ? ', ' . $backup['what'] : '' );
		} elseif ( $backup['switched_on'] ) {
			$schedule = 'WARNING: switched on in WPvivid, but no backup is queued in WP-Cron';
		} else {
			$schedule = 'WARNING: Disabled';
		}

		$lines[] = self::row( 'Schedule', $schedule );
		$lines[] = self::row( 'Server time', self::format_time( $backup['now'], $timezone ) );

		$last = $backup['last'];

		if ( null === $last ) {
			$lines[] = self::row( 'Last backup', 'Not found (WPvivid has no record of a backup)' );
		} else {
			$when = null !== $last['time'] ? self::format_time( $last['time'], $timezone ) : 'time not recorded';
			$text = $last['text'];

			if ( 'running' === $last['result'] ) {
				$text .= ' (started ' . $when . ')';
			} elseif ( 'FAILED - did not finish' === $text && null !== $last['activity'] ) {
				$text .= ' (no activity since ' . self::format_time( $last['activity'], $timezone ) . ')';
			}

			$lines[] = self::row( 'Last backup', $when . ' - ' . $text );
		}

		if ( null === $last || 'succeeded' !== $last['result'] ) {
			$lines[] = self::row(
				'Last successful',
				null !== $backup['last_successful']
					? self::format_time( $backup['last_successful'], $timezone ) . " (from WPvivid's backup history)"
					: 'none on record'
			);
		}

		if ( $backup['enabled'] ) {
			$lines[] = self::row( 'Next backup', null !== $backup['next'] ? self::format_time( $backup['next'], $timezone ) : 'not scheduled' );
		} else {
			$lines[] = self::row( 'Next backup', 'none (no backup is scheduled)' );
		}

		return $lines;
	}

	/**
	 * One labelled row of the backup block.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return string Line.
	 */
	private static function row( $label, $value ) {
		return '  ' . str_pad( $label, 16 ) . $value;
	}

	/**
	 * Site time with UTC in brackets, for checking against WPvivid's screen,
	 * which shows UTC: "Sun 29 Nov 2026 18:02 CST (30 Nov 00:02 UTC)".
	 *
	 * @param int          $timestamp Unix time.
	 * @param DateTimeZone $timezone  Site time zone.
	 * @return string Formatted time.
	 */
	public static function format_time( $timestamp, DateTimeZone $timezone ) {
		$utc   = new DateTimeImmutable( '@' . $timestamp );
		$local = $utc->setTimezone( $timezone );
		$same  = $utc->format( 'Y-m-d' ) === $local->format( 'Y-m-d' );

		return sprintf(
			'%s (%s UTC)',
			$local->format( 'D j M Y H:i T' ),
			$utc->format( $same ? 'H:i' : 'j M H:i' )
		);
	}

	/**
	 * A backup status that could not be read.
	 *
	 * @param string $reason Why.
	 * @return array Status.
	 */
	private static function not_checked( $reason ) {
		return array(
			'available' => false,
			'reason'    => $reason,
		);
	}
}
