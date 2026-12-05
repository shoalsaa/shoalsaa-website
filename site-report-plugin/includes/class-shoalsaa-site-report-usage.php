<?php
/**
 * Usage figures for the monthly report: Burst Statistics and Cloudflare.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Burst and Cloudflare usage for the monthly reporting period (design §1
 * and §4). Nothing here is written to the site. Figures that cannot be read
 * are reported as not checked, never estimated.
 *
 * Reporting period: whole days in the site time zone, from the day of the
 * previous scheduled monthly report up to the end of the day before this
 * run; the first run starts on the 1st of the month. Only a scheduled
 * monthly report moves the start, so a manual send during the month does
 * not shorten the next real report's period.
 *
 * Burst: its own statistics path, the one its dashboard uses
 * (Statistics_Data::get_data() and get_datatables_data()), after
 * Metric_Bootstrap::init(), as Burst's own scheduled reports do. The range
 * is 00:00:00 to 23:59:59 in the site time zone, the same as a custom range
 * on the Burst statistics page.
 *
 * Cloudflare: one read-only GraphQL query (httpRequests1dGroups) with the
 * credentials App for Cloudflare stores (API token, or email and API key),
 * for the zone it is set up for. Cloudflare's daily figures are whole days
 * in UTC, and the report says so.
 */
class ShoalsAA_Site_Report_Usage {

	/**
	 * Option holding the first day (Y-m-d) of the next reporting period.
	 */
	const PERIOD_START_OPTION = 'shoalsaa_site_report_period_start';

	/**
	 * Cloudflare GraphQL endpoint.
	 */
	const CLOUDFLARE_GRAPHQL = 'https://api.cloudflare.com/client/v4/graphql';

	/**
	 * Number of top pages listed.
	 */
	const TOP_PAGES = 5;

	/**
	 * The reporting period for a report generated at $now.
	 *
	 * @param DateTimeImmutable $now          Time of the report, in the site time zone.
	 * @param string            $stored_start First day of the period (Y-m-d), or '' for the 1st of the month.
	 * @return array{start: DateTimeImmutable, end: DateTimeImmutable, empty: bool} Start at 00:00:00, end at 23:59:59.
	 */
	public static function period( DateTimeImmutable $now, $stored_start ) {
		$start = false;

		if ( is_string( $stored_start ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $stored_start ) ) {
			$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $stored_start, $now->getTimezone() );
		}

		if ( false === $start || $start > $now ) {
			$start = $now->modify( 'first day of this month' )->setTime( 0, 0, 0 );
		}

		$end = $now->modify( '-1 day' )->setTime( 23, 59, 59 );

		return array(
			'start' => $start,
			'end'   => $end,
			'empty' => $end < $start,
		);
	}

	/**
	 * The stored start of the next reporting period.
	 *
	 * @return string Y-m-d, or '' when none is stored.
	 */
	public static function stored_period_start() {
		$stored = get_option( self::PERIOD_START_OPTION, '' );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Starts the next reporting period on the day of this scheduled report.
	 *
	 * @param DateTimeImmutable $now Time of the report, in the site time zone.
	 */
	public static function advance_period( DateTimeImmutable $now ) {
		update_option( self::PERIOD_START_OPTION, $now->format( 'Y-m-d' ), false );
	}

	/**
	 * Burst visitors, pageviews, sessions and top pages for the period.
	 *
	 * @param array $period From period().
	 * @return array available, reason, visitors, pageviews, sessions, top_pages (url => pageviews).
	 */
	public static function collect_burst( array $period ) {
		$data_class = 'Burst\\Admin\\Statistics\\Statistics_Data';
		$bootstrap  = 'Burst\\Admin\\Statistics\\Metric_Bootstrap';

		if ( ! class_exists( $data_class ) || ! class_exists( $bootstrap ) ) {
			return self::not_checked( 'Burst Statistics is not active on this site.' );
		}

		try {
			$bootstrap::init();

			$start  = $period['start']->getTimestamp();
			$end    = $period['end']->getTimestamp();
			$burst  = new $data_class();
			$totals = $burst->get_data( array( 'visitors', 'pageviews', 'sessions' ), $start, $end, array() );

			foreach ( array( 'visitors', 'pageviews', 'sessions' ) as $metric ) {
				if ( ! isset( $totals[ $metric ] ) || ! is_numeric( $totals[ $metric ] ) ) {
					return self::not_checked( 'Burst did not return ' . $metric . '.' );
				}
			}

			$table = $burst->get_datatables_data(
				array(
					'date_start' => $start,
					'date_end'   => $end,
					'metrics'    => array( 'page_url', 'pageviews' ),
					'group_by'   => array( 'page_url' ),
					'limit'      => self::TOP_PAGES,
				)
			);
		} catch ( Throwable $error ) {
			return self::not_checked( 'Burst query failed: ' . $error->getMessage() );
		}

		$top_pages = array();

		if ( isset( $table['data'] ) && is_array( $table['data'] ) ) {
			foreach ( $table['data'] as $row ) {
				if ( isset( $row['page_url'], $row['pageviews'] ) ) {
					$top_pages[ (string) $row['page_url'] ] = (int) $row['pageviews'];
				}
			}
		}

		return array(
			'available' => true,
			'visitors'  => (int) $totals['visitors'],
			'pageviews' => (int) $totals['pageviews'],
			'sessions'  => (int) $totals['sessions'],
			'top_pages' => $top_pages,
		);
	}

	/**
	 * Cloudflare zone analytics for the period, as whole UTC days.
	 *
	 * @param array $period From period().
	 * @return array available, reason, zone, and the figures from parse_cloudflare().
	 */
	public static function collect_cloudflare( array $period ) {
		$settings = get_option( 'app_for_cf', array() );

		if ( ! is_array( $settings ) ) {
			return self::not_checked( 'App for Cloudflare is not set up on this site.' );
		}

		$auth    = isset( $settings['cloudflareAuth'] ) && is_array( $settings['cloudflareAuth'] ) ? $settings['cloudflareAuth'] : array();
		$zone_id = isset( $settings['cfZoneId'] ) ? (string) $settings['cfZoneId'] : '';
		$headers = array( 'Content-Type' => 'application/json' );

		if ( ! empty( $auth['token'] ) ) {
			$headers['Authorization'] = 'Bearer ' . $auth['token'];
		} elseif ( ! empty( $auth['email'] ) && ! empty( $auth['api_key'] ) ) {
			$headers['X-Auth-Email'] = $auth['email'];
			$headers['X-Auth-Key']   = $auth['api_key'];
		} else {
			return self::not_checked( 'App for Cloudflare has no stored Cloudflare credentials.' );
		}

		if ( '' === $zone_id ) {
			return self::not_checked( 'App for Cloudflare has no Cloudflare zone selected.' );
		}

		$query = 'query ShoalsAASiteReport($zoneTag: string, $since: string, $until: string) {
			viewer {
				zones(filter: {zoneTag: $zoneTag}) {
					totals: httpRequests1dGroups(limit: 1, filter: {date_geq: $since, date_leq: $until}) {
						sum { requests cachedRequests bytes cachedBytes threats pageViews }
						uniq { uniques }
					}
				}
			}
		}';

		$response = wp_remote_post(
			self::CLOUDFLARE_GRAPHQL,
			array(
				'timeout' => 20,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'query'     => $query,
						'variables' => array(
							'zoneTag' => $zone_id,
							'since'   => $period['start']->format( 'Y-m-d' ),
							'until'   => $period['end']->format( 'Y-m-d' ),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::not_checked( 'Cloudflare could not be reached: ' . $response->get_error_message() );
		}

		$result = self::parse_cloudflare(
			(int) wp_remote_retrieve_response_code( $response ),
			json_decode( wp_remote_retrieve_body( $response ), true )
		);

		$result['zone'] = isset( $settings['cfZone'] ) ? (string) $settings['cfZone'] : '';

		return $result;
	}

	/**
	 * Reads the totals from a Cloudflare GraphQL response.
	 *
	 * @param int   $status  HTTP status code.
	 * @param mixed $decoded Decoded JSON body.
	 * @return array available, reason, uniques, requests, cached_requests, bytes, cached_bytes, threats, pageviews.
	 */
	public static function parse_cloudflare( $status, $decoded ) {
		if ( ! is_array( $decoded ) ) {
			return self::not_checked( sprintf( 'Cloudflare returned an unreadable response (HTTP %d).', $status ) );
		}

		if ( ! empty( $decoded['errors'] ) ) {
			$first   = reset( $decoded['errors'] );
			$message = is_array( $first ) && isset( $first['message'] ) ? (string) $first['message'] : 'unknown error';
			return self::not_checked( 'Cloudflare returned an error: ' . $message );
		}

		if ( 200 !== $status ) {
			return self::not_checked( sprintf( 'Cloudflare returned HTTP %d.', $status ) );
		}

		$zones = isset( $decoded['data']['viewer']['zones'] ) ? $decoded['data']['viewer']['zones'] : null;

		if ( ! is_array( $zones ) || ! $zones ) {
			return self::not_checked( 'Cloudflare returned no data for the zone; check the API token permissions.' );
		}

		$totals = isset( $zones[0]['totals'][0] ) ? $zones[0]['totals'][0] : null;

		if ( null === $totals ) {
			// The zone answered but has no traffic rows in the period.
			$totals = array(
				'sum'  => array(),
				'uniq' => array(),
			);
		}

		$sum = isset( $totals['sum'] ) ? $totals['sum'] : array();

		return array(
			'available'       => true,
			'uniques'         => isset( $totals['uniq']['uniques'] ) ? (int) $totals['uniq']['uniques'] : 0,
			'requests'        => isset( $sum['requests'] ) ? (int) $sum['requests'] : 0,
			'cached_requests' => isset( $sum['cachedRequests'] ) ? (int) $sum['cachedRequests'] : 0,
			'bytes'           => isset( $sum['bytes'] ) ? (int) $sum['bytes'] : 0,
			'cached_bytes'    => isset( $sum['cachedBytes'] ) ? (int) $sum['cachedBytes'] : 0,
			'threats'         => isset( $sum['threats'] ) ? (int) $sum['threats'] : 0,
			'pageviews'       => isset( $sum['pageViews'] ) ? (int) $sum['pageViews'] : 0,
		);
	}

	/**
	 * The reporting-period line for the top of the monthly report.
	 *
	 * @param array $period From period().
	 * @param bool  $manual Whether the report was started from the admin page.
	 * @return string[] Lines of text.
	 */
	public static function format_period( array $period, $manual ) {
		$lines = array(
			sprintf(
				'Reporting period: %s to %s (whole days, site time zone)',
				$period['start']->format( 'l j F Y' ),
				$period['end']->format( 'l j F Y' )
			),
		);

		if ( $manual ) {
			$lines[] = 'A manual send does not move the start of the next reporting period.';
		}

		return $lines;
	}

	/**
	 * The usage section of the monthly report.
	 *
	 * @param array $period     From period().
	 * @param array $burst      From collect_burst().
	 * @param array $cloudflare From collect_cloudflare().
	 * @return string[] Lines of text.
	 */
	public static function format( array $period, array $burst, array $cloudflare ) {
		$lines = array( 'USAGE' );

		if ( $period['empty'] ) {
			$lines[] = 'Not checked: the reporting period has no complete day yet.';
			return $lines;
		}

		$lines[] = 'Burst Statistics:';

		if ( empty( $burst['available'] ) ) {
			$lines[] = '  Not checked: ' . $burst['reason'];
		} else {
			$lines[] = '  Visitors: ' . number_format( $burst['visitors'] );
			$lines[] = '  Pageviews: ' . number_format( $burst['pageviews'] );
			$lines[] = '  Sessions: ' . number_format( $burst['sessions'] );

			if ( $burst['top_pages'] ) {
				$lines[] = '  Top pages (pageviews):';
				$width   = strlen( number_format( max( $burst['top_pages'] ) ) );

				foreach ( $burst['top_pages'] as $url => $views ) {
					$lines[] = sprintf( '    %s  %s', str_pad( number_format( $views ), $width, ' ', STR_PAD_LEFT ), $url );
				}
			}
		}

		$lines[] = '';
		$lines[] = sprintf(
			'Cloudflare (%s to %s, whole days in UTC):',
			$period['start']->format( 'j M Y' ),
			$period['end']->format( 'j M Y' )
		);
		$lines[] = sprintf(
			'  Cloudflare counts whole UTC days, so this is not exactly the reporting period: each day starts at %s site time.',
			( new DateTimeImmutable( $period['start']->format( 'Y-m-d' ) . ' 00:00:00', new DateTimeZone( 'UTC' ) ) )
				->setTimezone( $period['start']->getTimezone() )
				->format( 'H:i' )
		);

		if ( empty( $cloudflare['available'] ) ) {
			$lines[] = '  Not checked: ' . $cloudflare['reason'];
			return $lines;
		}

		if ( ! empty( $cloudflare['zone'] ) ) {
			$lines[] = '  Zone: ' . $cloudflare['zone'] . ' (all hostnames in the zone)';
		}

		$lines[] = '  Unique visitors: ' . number_format( $cloudflare['uniques'] );
		$lines[] = '  Total requests: ' . number_format( $cloudflare['requests'] );
		$lines[] = sprintf(
			'  Cached requests: %s (%s)',
			number_format( $cloudflare['cached_requests'] ),
			self::percent( $cloudflare['cached_requests'], $cloudflare['requests'] )
		);
		$lines[] = '  Data served: ' . self::bytes( $cloudflare['bytes'] );
		$lines[] = sprintf(
			'  Data cached: %s (%s)',
			self::bytes( $cloudflare['cached_bytes'] ),
			self::percent( $cloudflare['cached_bytes'], $cloudflare['bytes'] )
		);
		$lines[] = '  Threats: ' . number_format( $cloudflare['threats'] );

		return $lines;
	}

	/**
	 * A failed source.
	 *
	 * @param string $reason Why the source was not checked.
	 * @return array available false, reason.
	 */
	private static function not_checked( $reason ) {
		return array(
			'available' => false,
			'reason'    => $reason,
		);
	}

	/**
	 * A share as a percentage with two decimals.
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 * @return string Percentage, or 'n/a' when the whole is zero.
	 */
	private static function percent( $part, $whole ) {
		return $whole > 0 ? number_format( 100 * $part / $whole, 2 ) . '%' : 'n/a';
	}

	/**
	 * A byte count in decimal units (1 GB = 1,000,000,000 bytes).
	 *
	 * @param int $bytes Bytes.
	 * @return string Size.
	 */
	private static function bytes( $bytes ) {
		foreach ( array(
			'TB' => 1e12,
			'GB' => 1e9,
			'MB' => 1e6,
			'kB' => 1e3,
		) as $unit => $size ) {
			if ( $bytes >= $size ) {
				return number_format( $bytes / $size, 2 ) . ' ' . $unit;
			}
		}

		return $bytes . ' bytes';
	}
}
