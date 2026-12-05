<?php
/**
 * Reads the WPvivid backup schedule status.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * The WPvivid "Backup Schedule" summary (design §4): schedule status,
 * recurrence, next backup, and the last backup's time, type and result.
 * The same fields appear in both reports. Backup archives are never opened,
 * validated or restored.
 *
 * Sources, checked against WPvivid 0.9.140:
 *
 * - Schedule: WPvivid_Schedule::get_schedule(), which reads the
 *   wpvivid_main_schedule_event cron event, exactly as the WPvivid page does.
 * - Last backup: WPvivid_Option::get_last_backup_message() (the
 *   wpvivid_last_msg value, kept in WPvivid's own table) gives its id and
 *   start time. Its result comes from that backup's entry in the
 *   wpvivid_backup_reports option, written when the backup ends; failing
 *   that, from the message's own status. The WPvivid page shows any status
 *   it does not recognise as "Succeeded"; this report says "unknown".
 * - Type (Manual, Cron, ...): the wpvivid_backup_list entry, while the
 *   backup is still kept.
 *
 * The WPvivid page shows times in UTC; the report uses the site time zone.
 */
class ShoalsAA_Site_Report_Backup {

	/**
	 * Collects the backup status from WPvivid.
	 *
	 * @return array Backup status, as returned by interpret().
	 */
	public static function collect() {
		if ( ! class_exists( 'WPvivid_Schedule' ) || ! class_exists( 'WPvivid_Option' ) ) {
			return array(
				'available' => false,
				'reason'    => 'WPvivid Backup is not active on this site.',
			);
		}

		$schedules  = wp_get_schedules();
		$recurrence = wp_get_schedule( 'wpvivid_main_schedule_event' );
		$labels     = array();

		if ( is_string( $recurrence ) && isset( $schedules[ $recurrence ]['display'] ) ) {
			$labels[ $recurrence ] = $schedules[ $recurrence ]['display'];
		}

		return self::interpret(
			defined( 'WPVIVID_PLUGIN_VERSION' ) ? WPVIVID_PLUGIN_VERSION : '',
			(array) WPvivid_Schedule::get_schedule(),
			(array) WPvivid_Option::get_last_backup_message( array() ),
			(array) get_option( 'wpvivid_backup_reports', array() ),
			(array) get_option( 'wpvivid_backup_list', array() ),
			$labels
		);
	}

	/**
	 * Turns WPvivid's stored data into the backup status.
	 *
	 * @param string $version      WPvivid version.
	 * @param array  $schedule     From WPvivid_Schedule::get_schedule().
	 * @param array  $last_message From WPvivid_Option::get_last_backup_message().
	 * @param array  $reports      The wpvivid_backup_reports option.
	 * @param array  $backup_list  The wpvivid_backup_list option.
	 * @param array  $labels       Recurrence slug => display name.
	 * @return array Backup status: available, version, enabled, recurrence,
	 *               next (timestamp or null), last (array or null).
	 */
	public static function interpret( $version, array $schedule, array $last_message, array $reports, array $backup_list, array $labels ) {
		$enabled    = ! empty( $schedule['enable'] );
		$recurrence = '';

		if ( $enabled && ! empty( $schedule['recurrence'] ) ) {
			$slug       = $schedule['recurrence'];
			$recurrence = isset( $labels[ $slug ] ) ? $labels[ $slug ] : $slug;
		}

		return array(
			'available'  => true,
			'version'    => (string) $version,
			'enabled'    => $enabled,
			'recurrence' => $recurrence,
			'next'       => $enabled && ! empty( $schedule['next_start'] ) ? (int) $schedule['next_start'] : null,
			'last'       => self::last_backup( $last_message, $reports, $backup_list ),
		);
	}

	/**
	 * The last backup: id, time, type and result.
	 *
	 * @param array $last_message From WPvivid_Option::get_last_backup_message().
	 * @param array $reports      The wpvivid_backup_reports option.
	 * @param array $backup_list  The wpvivid_backup_list option.
	 * @return array|null Last backup (id, time, type, result, detail), or null when WPvivid has none.
	 */
	private static function last_backup( array $last_message, array $reports, array $backup_list ) {
		$id     = isset( $last_message['id'] ) ? (string) $last_message['id'] : '';
		$status = isset( $last_message['status'] ) && is_array( $last_message['status'] ) ? $last_message['status'] : array();
		$time   = isset( $status['start_time'] ) ? (int) $status['start_time'] : 0;

		if ( '' === $id ) {
			// No last message: fall back to the newest backup report.
			foreach ( $reports as $key => $report ) {
				if ( isset( $report['backup_time'] ) && (int) $report['backup_time'] > $time ) {
					$id   = (string) $key;
					$time = (int) $report['backup_time'];
				}
			}
		}

		if ( '' === $id ) {
			return null;
		}

		$result = 'unknown';
		$detail = '';

		if ( isset( $reports[ $id ]['status'] ) && is_string( $reports[ $id ]['status'] ) ) {
			$report = $reports[ $id ]['status'];

			if ( 0 === strpos( $report, 'Succeeded' ) ) {
				$result = 'succeeded';
			} elseif ( 0 === strpos( $report, 'Failed' ) || 0 === strpos( $report, 'Canceled' ) ) {
				$result = 'failed';
				$detail = $report;
			}
		}

		if ( 'unknown' === $result && isset( $status['str'] ) ) {
			if ( 'completed' === $status['str'] ) {
				$result = 'succeeded';
			} elseif ( 'error' === $status['str'] || 'cancel' === $status['str'] ) {
				$result = 'failed';
				$detail = isset( $status['error'] ) && is_string( $status['error'] ) ? $status['error'] : '';
			} else {
				$detail = 'WPvivid status: ' . $status['str'];
			}
		}

		return array(
			'id'     => $id,
			'time'   => $time > 0 ? $time : null,
			'type'   => isset( $backup_list[ $id ]['type'] ) ? (string) $backup_list[ $id ]['type'] : '',
			'result' => $result,
			'detail' => $detail,
		);
	}

	/**
	 * Alerts for the top of both reports: a failed last backup and a
	 * schedule that is not enabled.
	 *
	 * @param array $backup Backup status.
	 * @return string[] One line per alert; empty when there is nothing to flag.
	 */
	public static function alerts( array $backup ) {
		if ( empty( $backup['available'] ) ) {
			return array();
		}

		$alerts = array();

		if ( null !== $backup['last'] && 'failed' === $backup['last']['result'] ) {
			$alerts[] = 'LAST BACKUP FAILED. Check WPvivid Backup on this site.';
		}

		if ( ! $backup['enabled'] ) {
			$alerts[] = 'WARNING: the WPvivid backup schedule is Disabled. No backups will run until it is enabled.';
		}

		return $alerts;
	}

	/**
	 * The backup section of a report.
	 *
	 * @param array        $backup   Backup status.
	 * @param DateTimeZone $timezone Site time zone.
	 * @return string[] Lines of text.
	 */
	public static function format( array $backup, DateTimeZone $timezone ) {
		$lines = array( 'BACKUP STATUS (WPvivid)' );

		if ( empty( $backup['available'] ) ) {
			$lines[] = 'Not checked: ' . $backup['reason'];
			return $lines;
		}

		if ( '' !== $backup['version'] ) {
			$lines[] = 'WPvivid ' . $backup['version'];
		}

		if ( $backup['enabled'] ) {
			$lines[] = 'Schedule: Enabled' . ( '' !== $backup['recurrence'] ? ', ' . $backup['recurrence'] : '' );
			$lines[] = 'Next backup: ' . ( null !== $backup['next'] ? self::format_time( $backup['next'], $timezone ) : 'not scheduled' );
		} else {
			$lines[] = 'Schedule: WARNING - Disabled';
			$lines[] = 'Next backup: none (schedule disabled)';
		}

		$last = $backup['last'];

		if ( null === $last ) {
			$lines[] = 'Last backup: none recorded by WPvivid';
		} else {
			$when    = null !== $last['time'] ? self::format_time( $last['time'], $timezone ) : 'time not recorded';
			$type    = '' !== $last['type'] ? ' (' . $last['type'] . ')' : '';
			$lines[] = 'Last backup: ' . $when . $type;

			$result = array(
				'succeeded' => 'Succeeded',
				'failed'    => 'FAILED',
				'unknown'   => 'unknown',
			)[ $last['result'] ];

			$lines[] = 'Last result: ' . $result . ( '' !== $last['detail'] ? ' (' . $last['detail'] . ')' : '' );
		}

		$lines[] = 'Times are in the site time zone; the WPvivid page shows them in UTC.';

		return $lines;
	}

	/**
	 * A timestamp in the site time zone.
	 *
	 * @param int          $timestamp Unix timestamp.
	 * @param DateTimeZone $timezone  Site time zone.
	 * @return string Formatted time.
	 */
	private static function format_time( $timestamp, DateTimeZone $timezone ) {
		return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $timezone )->format( 'l j F Y, H:i T' );
	}
}
