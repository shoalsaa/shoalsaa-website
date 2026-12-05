<?php
/**
 * Usage figures for the monthly report: Burst Statistics and Cloudflare.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Burst and Cloudflare usage for the monthly reporting period (design §1,
 * §4 and Appendix C.1, C.2 and C.4). Nothing here is written to the site.
 * Figures that cannot be read are reported as not checked, never estimated.
 *
 * Reporting period (C.4): whole days in the site time zone, from the local
 * date of the previous monthly snapshot (or the 1st of the month when there
 * is none) through the day before this run. A manual monthly run replaces
 * the monthly snapshot too, so it also moves the next period's start.
 *
 * Burst (C.2): its own Statistics_Data class, the code behind its
 * statistics page, for 00:00:00 to 23:59:59 in the site time zone.
 *
 * Cloudflare (C.1): one read-only GraphQL request for Cloudflare's daily
 * records (httpRequests1dGroups), with the credentials App for Cloudflare
 * stores, summed over the days returned. Cloudflare counts whole UTC days.
 */
class ShoalsAA_Site_Report_Usage {

	/**
	 * Cloudflare GraphQL endpoint.
	 */
	const CLOUDFLARE_GRAPHQL = 'https://api.cloudflare.com/client/v4/graphql';

	/**
	 * Number of top pages listed.
	 */
	const TOP_PAGES = 10;

	/**
	 * The reporting period for a report generated at $now.
	 *
	 * @param DateTimeImmutable $now      Time of the report, in the site time zone.
	 * @param int|null          $previous When the previous monthly snapshot was taken, or null for none.
	 * @return array{start: DateTimeImmutable, end: DateTimeImmutable, run: DateTimeImmutable, days: int, empty: bool}
	 *               Start at 00:00:00, end at 23:59:59, run at 00:00:00 on the day of the run.
	 */
	public static function period( DateTimeImmutable $now, $previous ) {
		$run   = $now->setTime( 0, 0, 0 );
		$start = null;

		if ( null !== $previous ) {
			$start = ( new DateTimeImmutable( '@' . (int) $previous ) )->setTimezone( $now->getTimezone() )->setTime( 0, 0, 0 );
		}

		if ( null === $start || $start > $run ) {
			$start = $now->modify( 'first day of this month' )->setTime( 0, 0, 0 );
		}

		$end  = $run->modify( '-1 day' )->setTime( 23, 59, 59 );
		$days = (int) $start->diff( $run )->days;

		return array(
			'start' => $start,
			'end'   => $end,
			'run'   => $run,
			'days'  => $days,
			'empty' => 0 === $days,
		);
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
		$version    = self::plugin_version( 'burst-statistics/burst.php' );

		try {
			if ( ! is_plugin_active( 'burst-statistics/burst.php' ) ) {
				return self::not_checked( 'Burst Statistics is not active on this site.' );
			}

			if ( ! class_exists( $data_class ) || ! method_exists( $data_class, 'get_data' ) || ! method_exists( $data_class, 'get_datatables_data' ) ) {
				return self::not_checked( "Burst's statistics interface was not found (Burst " . $version . ').' );
			}

			// Burst registers its query handlers here; outside wp-admin they are not
			// loaded yet, and only visitors come back. Burst's own scheduled reports
			// make the same call. It builds in-memory registries and writes nothing.
			if ( class_exists( $bootstrap ) && method_exists( $bootstrap, 'init' ) ) {
				$bootstrap::init();
			}

			$start  = $period['start']->getTimestamp();
			$end    = $period['end']->getTimestamp();
			$burst  = new $data_class();
			$totals = $burst->get_data( array( 'visitors', 'pageviews', 'sessions' ), $start, $end, array() );

			foreach ( array( 'visitors', 'pageviews', 'sessions' ) as $metric ) {
				if ( ! isset( $totals[ $metric ] ) || ! is_numeric( $totals[ $metric ] ) ) {
					return self::not_checked( 'Burst did not return ' . $metric . ' (Burst ' . $version . ').' );
				}
			}

			$table = $burst->get_datatables_data(
				array(
					'date_start' => $start,
					'date_end'   => $end,
					'metrics'    => array( 'page_url', 'pageviews' ),
					'group_by'   => array( 'page_url' ),
					'limit'      => self::TOP_PAGES,
					'id'         => 'pages',
				)
			);
		} catch ( Throwable $error ) {
			return self::not_checked( 'Burst query failed (Burst ' . $version . '): ' . $error->getMessage() );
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
		try {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( ! is_plugin_active( 'app-for-cf/app-for-cf.php' ) ) {
				return self::not_checked( 'App for Cloudflare is not active on this site.' );
			}

			$settings = get_option( 'app_for_cf', array() );
			$settings = is_array( $settings ) ? $settings : array();
			$auth     = isset( $settings['cloudflareAuth'] ) && is_array( $settings['cloudflareAuth'] ) ? $settings['cloudflareAuth'] : array();
			$zone_id  = isset( $settings['cfZoneId'] ) ? (string) $settings['cfZoneId'] : '';
			$headers  = array( 'Content-Type' => 'application/json' );

			if ( ! empty( $auth['token'] ) ) {
				$headers['Authorization'] = 'Bearer ' . $auth['token'];
			} elseif ( ! empty( $auth['email'] ) && ! empty( $auth['api_key'] ) ) {
				$headers['X-Auth-Email'] = $auth['email'];
				$headers['X-Auth-Key']   = $auth['api_key'];
			} else {
				return self::not_checked( 'App for Cloudflare has no Cloudflare login saved.' );
			}

			if ( '' === $zone_id ) {
				return self::not_checked( 'App for Cloudflare has no Cloudflare zone selected.' );
			}

			$query = 'query SiteReportZoneTotals($zoneTag: string, $since: string, $until: string) {
				viewer {
					zones(filter: {zoneTag: $zoneTag}) {
						totals: httpRequests1dGroups(limit: 1, filter: {date_geq: $since, date_lt: $until}) {
							uniq { uniques }
						}
						days: httpRequests1dGroups(orderBy: [date_ASC], limit: 40, filter: {date_geq: $since, date_lt: $until}) {
							dimensions { date }
							uniq { uniques }
							sum { requests cachedRequests bytes cachedBytes threats pageViews }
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
							'operationName' => 'SiteReportZoneTotals',
							'query'         => $query,
							'variables'     => array(
								'zoneTag' => $zone_id,
								'since'   => $period['start']->format( 'Y-m-d' ),
								'until'   => $period['run']->format( 'Y-m-d' ),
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
		} catch ( Throwable $error ) {
			return self::not_checked( 'Cloudflare request failed: ' . $error->getMessage() );
		}

		$result['zone'] = isset( $settings['cfZone'] ) ? (string) $settings['cfZone'] : '';

		return $result;
	}

	/**
	 * Reads a Cloudflare GraphQL response (design C.1, "Response handling").
	 *
	 * @param int   $status  HTTP status code.
	 * @param mixed $decoded Decoded JSON body.
	 * @return array available, reason, uniques, requests, cached_requests, bytes, cached_bytes, threats, pageviews, days.
	 */
	public static function parse_cloudflare( $status, $decoded ) {
		$first_error = '';

		if ( is_array( $decoded ) && ! empty( $decoded['errors'] ) ) {
			$first       = reset( $decoded['errors'] );
			$first_error = is_array( $first ) && isset( $first['message'] ) ? (string) $first['message'] : 'unknown error';
		}

		if ( 200 !== $status ) {
			return self::not_checked( sprintf( 'Cloudflare returned HTTP %d%s.', $status, '' !== $first_error ? ': ' . $first_error : '' ) );
		}

		if ( ! is_array( $decoded ) ) {
			return self::not_checked( 'Cloudflare returned a response that is not JSON (HTTP 200).' );
		}

		if ( '' !== $first_error ) {
			return self::not_checked( 'Cloudflare returned an error (HTTP 200): ' . $first_error );
		}

		$zones = isset( $decoded['data']['viewer']['zones'] ) ? $decoded['data']['viewer']['zones'] : null;

		if ( ! is_array( $zones ) || ! $zones ) {
			return self::not_checked( 'Cloudflare returned no data for the zone (HTTP 200); check that the token has Zone > Analytics > Read.' );
		}

		$zone   = $zones[0];
		$result = array(
			'available'       => true,
			'uniques'         => isset( $zone['totals'][0]['uniq']['uniques'] ) ? (int) $zone['totals'][0]['uniq']['uniques'] : 0,
			'requests'        => 0,
			'cached_requests' => 0,
			'bytes'           => 0,
			'cached_bytes'    => 0,
			'threats'         => 0,
			'pageviews'       => 0,
			'days'            => 0,
		);
		$fields = array(
			'requests'        => 'requests',
			'cached_requests' => 'cachedRequests',
			'bytes'           => 'bytes',
			'cached_bytes'    => 'cachedBytes',
			'threats'         => 'threats',
			'pageviews'       => 'pageViews',
		);

		foreach ( isset( $zone['days'] ) && is_array( $zone['days'] ) ? $zone['days'] : array() as $day ) {
			++$result['days'];

			foreach ( $fields as $key => $field ) {
				$result[ $key ] += isset( $day['sum'][ $field ] ) ? (int) $day['sum'][ $field ] : 0;
			}
		}

		return $result;
	}

	/**
	 * The reporting-period lines for the top of the monthly report.
	 *
	 * @param array $period From period().
	 * @param bool  $manual Whether the report was started from the admin page.
	 * @return string[] Lines of text.
	 */
	public static function format_period( array $period, $manual ) {
		if ( $period['empty'] ) {
			$lines = array( 'Reporting period: none yet (the previous monthly report ran today).' );
		} else {
			$lines = array(
				sprintf(
					'Reporting period: %s to %s (%d days, site time zone)',
					$period['start']->format( 'D j M Y' ),
					$period['end']->format( 'D j M Y' ),
					$period['days']
				),
			);
		}

		if ( $manual ) {
			$lines[] = "A manual send replaces the monthly snapshot, so the next monthly report's period starts today.";
		}

		return $lines;
	}

	/**
	 * The usage sections of the monthly report: Burst, then Cloudflare.
	 *
	 * @param array $period     From period().
	 * @param array $burst      From collect_burst().
	 * @param array $cloudflare From collect_cloudflare().
	 * @return string[][] Sections, each a list of lines.
	 */
	public static function format( array $period, array $burst, array $cloudflare ) {
		$range = sprintf( '%s to %s', $period['start']->format( 'j M Y' ), $period['end']->format( 'j M Y' ) );

		if ( $period['empty'] ) {
			return array(
				array( 'BURST STATISTICS', '  Not checked: the reporting period has no complete day yet.' ),
				array( 'CLOUDFLARE', '  Not checked: the reporting period has no complete day yet.' ),
			);
		}

		$burst_lines = array( 'BURST STATISTICS - ' . $range );

		if ( empty( $burst['available'] ) ) {
			$burst_lines[] = '  Not checked: ' . $burst['reason'];
		} else {
			$burst_lines[] = self::row( 'Visitors', number_format( $burst['visitors'] ) );
			$burst_lines[] = self::row( 'Pageviews', number_format( $burst['pageviews'] ) );
			$burst_lines[] = self::row( 'Sessions', number_format( $burst['sessions'] ) );

			if ( $burst['top_pages'] ) {
				$burst_lines[] = '  Top pages by pageviews:';
				$width         = strlen( number_format( max( $burst['top_pages'] ) ) );

				foreach ( $burst['top_pages'] as $url => $views ) {
					$burst_lines[] = sprintf( '    %s  %s', str_pad( number_format( $views ), $width, ' ', STR_PAD_LEFT ), $url );
				}
			}
		}

		if ( empty( $cloudflare['available'] ) ) {
			$cloudflare_lines = array( 'CLOUDFLARE - ' . $range, '  Not checked: ' . $cloudflare['reason'] );
		} else {
			$zone             = '' !== $cloudflare['zone'] ? 'zone ' . $cloudflare['zone'] . ', all hostnames' : 'all hostnames';
			$cloudflare_lines = array(
				sprintf( 'CLOUDFLARE (%s) - %s, %d of %d days', $zone, $range, $cloudflare['days'], $period['days'] ),
				self::row( 'Unique visitors', number_format( $cloudflare['uniques'] ) ),
				self::row( 'Total requests', number_format( $cloudflare['requests'] ) ),
				self::row( 'Percent cached', self::percent( $cloudflare['cached_bytes'], $cloudflare['bytes'] ) . ' (by data)' ),
				self::row( 'Data served', self::bytes( $cloudflare['bytes'] ) ),
				self::row( 'Data cached', self::bytes( $cloudflare['cached_bytes'] ) ),
				self::row( 'Threats', number_format( $cloudflare['threats'] ) ),
			);

			if ( $cloudflare['days'] < $period['days'] ) {
				$cloudflare_lines[] = sprintf( '  Cloudflare returned %d of %d days; missing days are not filled in.', $cloudflare['days'], $period['days'] );
			}

			$cloudflare_lines[] = '  ' . self::utc_day_note( $period['start'] );
		}

		return array( $burst_lines, $cloudflare_lines );
	}

	/**
	 * Says plainly that Cloudflare's days are UTC days, not the reporting
	 * period's local days (design §1).
	 *
	 * @param DateTimeImmutable $start Start of the period, in the site time zone.
	 * @return string Note.
	 */
	private static function utc_day_note( DateTimeImmutable $start ) {
		$midnight = ( new DateTimeImmutable( $start->format( 'Y-m-d' ) . ' 00:00:00', new DateTimeZone( 'UTC' ) ) )
			->setTimezone( $start->getTimezone() );

		return sprintf(
			'Cloudflare counts days midnight to midnight UTC (%s to %s %s), so this is not exactly the reporting period.',
			$midnight->format( 'H:i' ),
			$midnight->format( 'H:i' ),
			$midnight->format( 'T' )
		);
	}

	/**
	 * One labelled row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return string Line.
	 */
	private static function row( $label, $value ) {
		return '  ' . str_pad( $label, 18 ) . $value;
	}

	/**
	 * A plugin's version from its header.
	 *
	 * @param string $file Plugin file.
	 * @return string Version, or 'version unknown'.
	 */
	private static function plugin_version( $file ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();

		return isset( $plugins[ $file ]['Version'] ) ? $plugins[ $file ]['Version'] : 'version unknown';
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
	 * A share as a percentage with two decimals (design C.1).
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 * @return string Percentage; 0.00% when the whole is zero.
	 */
	private static function percent( $part, $whole ) {
		return number_format( $whole > 0 ? 100 * $part / $whole : 0, 2 ) . '%';
	}

	/**
	 * A byte count in binary units (1 GB = 1024³ bytes, design C.1).
	 *
	 * @param int $bytes Bytes.
	 * @return string Size.
	 */
	private static function bytes( $bytes ) {
		foreach ( array(
			'TB' => 1099511627776,
			'GB' => 1073741824,
			'MB' => 1048576,
			'KB' => 1024,
		) as $unit => $size ) {
			if ( $bytes >= $size ) {
				return number_format( $bytes / $size, 2 ) . ' ' . $unit;
			}
		}

		return $bytes . ' bytes';
	}
}
