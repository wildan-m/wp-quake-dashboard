<?php
/**
 * USGS Earthquake API client.
 *
 * @package Quake_Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles communication with the USGS Earthquake Hazards API.
 */
class Quake_Dashboard_API_Client {

	/**
	 * USGS API base URL.
	 *
	 * @var string
	 */
	const API_BASE_URL = 'https://earthquake.usgs.gov/fdsnws/event/1/query';

	/**
	 * Transient key for cached data.
	 *
	 * @var string
	 */
	const CACHE_KEY = 'quake_dashboard_data';

	/**
	 * Fetches earthquake data from the USGS API.
	 *
	 * @param array $params Optional override parameters.
	 * @return array|WP_Error Array of earthquake records or WP_Error on failure.
	 */
	public function fetch_earthquakes( $params = array() ) {
		$cache_key  = self::CACHE_KEY . '_' . md5( wp_json_encode( $params ) );
		$cache_ttl  = absint( get_option( 'quake_dashboard_cache_duration', 15 ) ) * MINUTE_IN_SECONDS;
		$cached     = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$query_args = $this->build_query_args( $params );
		$url        = add_query_arg( $query_args, self::API_BASE_URL );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 15,
				'user-agent' => 'QuakeDashboard/' . QUAKE_DASHBOARD_VERSION . ' (WordPress Plugin)',
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			return new WP_Error(
				'quake_api_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'USGS API returned status %d.', 'quake-dashboard' ),
					$status_code
				)
			);
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! isset( $data['features'] ) ) {
			return new WP_Error(
				'quake_parse_error',
				__( 'Unable to parse USGS API response.', 'quake-dashboard' )
			);
		}

		$earthquakes = $this->parse_features( $data['features'] );

		set_transient( $cache_key, $earthquakes, $cache_ttl );

		return $earthquakes;
	}

	/**
	 * Builds the API query arguments.
	 *
	 * @param array $overrides Optional parameter overrides.
	 * @return array Query arguments.
	 */
	private function build_query_args( $overrides = array() ) {
		$min_magnitude = ! empty( $overrides['min_magnitude'] )
			? floatval( $overrides['min_magnitude'] )
			: floatval( get_option( 'quake_dashboard_min_magnitude', '2.5' ) );

		$time_range = ! empty( $overrides['time_range'] )
			? sanitize_text_field( $overrides['time_range'] )
			: get_option( 'quake_dashboard_time_range', 'day' );

		$limit = ! empty( $overrides['limit'] )
			? absint( $overrides['limit'] )
			: absint( get_option( 'quake_dashboard_max_results', 20 ) );

		$start_time = $this->get_start_time( $time_range );

		return array(
			'format'    => 'geojson',
			'starttime' => $start_time,
			'minmagnitude' => $min_magnitude,
			'limit'     => min( $limit, 200 ),
			'orderby'   => 'time',
		);
	}

	/**
	 * Calculates the start time based on the selected time range.
	 *
	 * @param string $range Time range identifier (hour, day, week).
	 * @return string ISO 8601 formatted date string.
	 */
	private function get_start_time( $range ) {
		$now = current_time( 'timestamp', true );

		switch ( $range ) {
			case 'hour':
				$offset = HOUR_IN_SECONDS;
				break;
			case 'week':
				$offset = WEEK_IN_SECONDS;
				break;
			case 'day':
			default:
				$offset = DAY_IN_SECONDS;
				break;
		}

		return gmdate( 'Y-m-d\TH:i:s', $now - $offset );
	}

	/**
	 * Parses GeoJSON features into a structured array.
	 *
	 * @param array $features GeoJSON feature collection.
	 * @return array Parsed earthquake records.
	 */
	private function parse_features( $features ) {
		$earthquakes = array();

		foreach ( $features as $feature ) {
			$props  = $feature['properties'];
			$coords = $feature['geometry']['coordinates'];

			$earthquakes[] = array(
				'id'        => sanitize_text_field( $feature['id'] ),
				'magnitude' => floatval( $props['mag'] ),
				'location'  => sanitize_text_field( $props['place'] ),
				'time'      => absint( $props['time'] ),
				'depth'     => floatval( $coords[2] ),
				'latitude'  => floatval( $coords[1] ),
				'longitude' => floatval( $coords[0] ),
				'url'       => esc_url_raw( $props['url'] ),
				'status'    => sanitize_text_field( $props['status'] ),
				'tsunami'   => absint( $props['tsunami'] ),
				'type'      => sanitize_text_field( $props['type'] ),
			);
		}

		return $earthquakes;
	}

	/**
	 * Clears the earthquake data cache.
	 */
	public function clear_cache() {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				'_transient_' . self::CACHE_KEY . '%'
			)
		);
	}
}
