<?php
/**
 * Plugin settings.
 *
 * @package Quake_Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the Quake Dashboard settings page using the WordPress Settings API.
 */
class Quake_Dashboard_Settings {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'quake-dashboard-settings';

	/**
	 * Option group name.
	 *
	 * @var string
	 */
	const OPTION_GROUP = 'quake_dashboard_options';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Registers all settings, sections, and fields.
	 */
	public function register_settings() {

		// Section: Data Filters.
		add_settings_section(
			'quake_dashboard_filters',
			__( 'Data Filters', 'quake-dashboard' ),
			array( $this, 'render_filters_section' ),
			self::PAGE_SLUG
		);

		// Min Magnitude.
		register_setting( self::OPTION_GROUP, 'quake_dashboard_min_magnitude', array(
			'type'              => 'number',
			'sanitize_callback' => array( $this, 'sanitize_magnitude' ),
			'default'           => '2.5',
		) );

		add_settings_field(
			'quake_dashboard_min_magnitude',
			__( 'Minimum Magnitude', 'quake-dashboard' ),
			array( $this, 'render_magnitude_field' ),
			self::PAGE_SLUG,
			'quake_dashboard_filters'
		);

		// Time Range.
		register_setting( self::OPTION_GROUP, 'quake_dashboard_time_range', array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_time_range' ),
			'default'           => 'day',
		) );

		add_settings_field(
			'quake_dashboard_time_range',
			__( 'Time Range', 'quake-dashboard' ),
			array( $this, 'render_time_range_field' ),
			self::PAGE_SLUG,
			'quake_dashboard_filters'
		);

		// Max Results.
		register_setting( self::OPTION_GROUP, 'quake_dashboard_max_results', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_max_results' ),
			'default'           => 20,
		) );

		add_settings_field(
			'quake_dashboard_max_results',
			__( 'Maximum Results', 'quake-dashboard' ),
			array( $this, 'render_max_results_field' ),
			self::PAGE_SLUG,
			'quake_dashboard_filters'
		);

		// Section: Performance.
		add_settings_section(
			'quake_dashboard_performance',
			__( 'Performance', 'quake-dashboard' ),
			array( $this, 'render_performance_section' ),
			self::PAGE_SLUG
		);

		// Cache Duration.
		register_setting( self::OPTION_GROUP, 'quake_dashboard_cache_duration', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_cache_duration' ),
			'default'           => 15,
		) );

		add_settings_field(
			'quake_dashboard_cache_duration',
			__( 'Cache Duration', 'quake-dashboard' ),
			array( $this, 'render_cache_duration_field' ),
			self::PAGE_SLUG,
			'quake_dashboard_performance'
		);
	}

	/**
	 * Renders the settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['clear_cache'] ) && wp_verify_nonce( $_GET['_wpnonce'], 'quake_clear_cache' ) ) {
			$api_client = new Quake_Dashboard_API_Client();
			$api_client->clear_cache();
			add_settings_error( self::OPTION_GROUP, 'cache_cleared', __( 'Cache cleared successfully.', 'quake-dashboard' ), 'updated' );
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Quake Dashboard Settings', 'quake-dashboard' ); ?></h1>

			<?php settings_errors( self::OPTION_GROUP ); ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Cache Management', 'quake-dashboard' ); ?></h2>
			<p><?php esc_html_e( 'Clear the cached earthquake data to fetch fresh results from the USGS API.', 'quake-dashboard' ); ?></p>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&clear_cache=1' ), 'quake_clear_cache' ) ); ?>" class="button button-secondary">
				<?php esc_html_e( 'Clear Cache', 'quake-dashboard' ); ?>
			</a>

			<hr>
			<h2><?php esc_html_e( 'Shortcode', 'quake-dashboard' ); ?></h2>
			<p><?php esc_html_e( 'Use the following shortcode to embed the dashboard on any page or post:', 'quake-dashboard' ); ?></p>
			<code>[quake_dashboard]</code>
			<p class="description">
				<?php esc_html_e( 'Optional attributes: min_magnitude, time_range (hour|day|week), limit', 'quake-dashboard' ); ?>
			</p>
			<code>[quake_dashboard min_magnitude="4.0" time_range="week" limit="50"]</code>
		</div>
		<?php
	}

	/**
	 * Renders the filters section description.
	 */
	public function render_filters_section() {
		echo '<p>' . esc_html__( 'Configure which earthquakes appear in the dashboard.', 'quake-dashboard' ) . '</p>';
	}

	/**
	 * Renders the performance section description.
	 */
	public function render_performance_section() {
		echo '<p>' . esc_html__( 'Control how often the plugin fetches data from the USGS API.', 'quake-dashboard' ) . '</p>';
	}

	/**
	 * Renders the minimum magnitude field.
	 */
	public function render_magnitude_field() {
		$value = get_option( 'quake_dashboard_min_magnitude', '2.5' );
		?>
		<input type="number" name="quake_dashboard_min_magnitude" value="<?php echo esc_attr( $value ); ?>" min="0" max="10" step="0.1" class="small-text">
		<p class="description"><?php esc_html_e( 'Only show earthquakes at or above this magnitude (0-10).', 'quake-dashboard' ); ?></p>
		<?php
	}

	/**
	 * Renders the time range field.
	 */
	public function render_time_range_field() {
		$value   = get_option( 'quake_dashboard_time_range', 'day' );
		$options = array(
			'hour' => __( 'Past Hour', 'quake-dashboard' ),
			'day'  => __( 'Past 24 Hours', 'quake-dashboard' ),
			'week' => __( 'Past 7 Days', 'quake-dashboard' ),
		);
		?>
		<select name="quake_dashboard_time_range">
			<?php foreach ( $options as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'How far back to look for earthquake events.', 'quake-dashboard' ); ?></p>
		<?php
	}

	/**
	 * Renders the max results field.
	 */
	public function render_max_results_field() {
		$value = get_option( 'quake_dashboard_max_results', 20 );
		?>
		<input type="number" name="quake_dashboard_max_results" value="<?php echo esc_attr( $value ); ?>" min="1" max="200" step="1" class="small-text">
		<p class="description"><?php esc_html_e( 'Maximum number of earthquakes to display (1-200).', 'quake-dashboard' ); ?></p>
		<?php
	}

	/**
	 * Renders the cache duration field.
	 */
	public function render_cache_duration_field() {
		$value = get_option( 'quake_dashboard_cache_duration', 15 );
		?>
		<input type="number" name="quake_dashboard_cache_duration" value="<?php echo esc_attr( $value ); ?>" min="1" max="1440" step="1" class="small-text">
		<span><?php esc_html_e( 'minutes', 'quake-dashboard' ); ?></span>
		<p class="description"><?php esc_html_e( 'How long to cache API responses before fetching new data (1-1440 minutes).', 'quake-dashboard' ); ?></p>
		<?php
	}

	/**
	 * Sanitizes the magnitude value.
	 *
	 * @param mixed $value Input value.
	 * @return string Sanitized magnitude.
	 */
	public function sanitize_magnitude( $value ) {
		$value = floatval( $value );
		return (string) max( 0, min( 10, $value ) );
	}

	/**
	 * Sanitizes the time range value.
	 *
	 * @param mixed $value Input value.
	 * @return string Sanitized time range.
	 */
	public function sanitize_time_range( $value ) {
		$allowed = array( 'hour', 'day', 'week' );
		return in_array( $value, $allowed, true ) ? $value : 'day';
	}

	/**
	 * Sanitizes the max results value.
	 *
	 * @param mixed $value Input value.
	 * @return int Sanitized max results.
	 */
	public function sanitize_max_results( $value ) {
		return max( 1, min( 200, absint( $value ) ) );
	}

	/**
	 * Sanitizes the cache duration value.
	 *
	 * @param mixed $value Input value.
	 * @return int Sanitized cache duration in minutes.
	 */
	public function sanitize_cache_duration( $value ) {
		return max( 1, min( 1440, absint( $value ) ) );
	}
}
