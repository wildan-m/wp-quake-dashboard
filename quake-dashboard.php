<?php
/**
 * Plugin Name: Quake Dashboard
 * Plugin URI:  https://github.com/nicholasgriffintn/wp-quake-dashboard
 * Description: Real-time earthquake monitoring dashboard powered by the USGS Earthquake Hazards API. Displays recent seismic events with magnitude filtering, color-coded severity, and configurable auto-refresh.
 * Version:     1.0.0
 * Author:      Wildan Muhlis
 * Author URI:  https://github.com/nicholasgriffintn
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: quake-dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QUAKE_DASHBOARD_VERSION', '1.0.0' );
define( 'QUAKE_DASHBOARD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QUAKE_DASHBOARD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once QUAKE_DASHBOARD_PLUGIN_DIR . 'includes/class-api-client.php';
require_once QUAKE_DASHBOARD_PLUGIN_DIR . 'includes/class-dashboard-renderer.php';
require_once QUAKE_DASHBOARD_PLUGIN_DIR . 'includes/class-settings.php';

/**
 * Main plugin class.
 */
final class Quake_Dashboard {

	/**
	 * Singleton instance.
	 *
	 * @var Quake_Dashboard|null
	 */
	private static $instance = null;

	/**
	 * API client instance.
	 *
	 * @var Quake_Dashboard_API_Client
	 */
	public $api_client;

	/**
	 * Dashboard renderer instance.
	 *
	 * @var Quake_Dashboard_Renderer
	 */
	public $renderer;

	/**
	 * Settings instance.
	 *
	 * @var Quake_Dashboard_Settings
	 */
	public $settings;

	/**
	 * Returns the singleton instance.
	 *
	 * @return Quake_Dashboard
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->api_client = new Quake_Dashboard_API_Client();
		$this->renderer   = new Quake_Dashboard_Renderer( $this->api_client );
		$this->settings   = new Quake_Dashboard_Settings();

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_quake_dashboard_refresh', array( $this, 'ajax_refresh' ) );
		add_action( 'wp_ajax_nopriv_quake_dashboard_refresh', array( $this, 'ajax_refresh' ) );

		add_shortcode( 'quake_dashboard', array( $this, 'render_shortcode' ) );

		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );
	}

	/**
	 * Registers the admin menu page.
	 */
	public function register_admin_menu() {
		add_menu_page(
			__( 'Quake Dashboard', 'quake-dashboard' ),
			__( 'Quake Dashboard', 'quake-dashboard' ),
			'manage_options',
			'quake-dashboard',
			array( $this, 'render_admin_page' ),
			'dashicons-location-alt',
			30
		);

		add_submenu_page(
			'quake-dashboard',
			__( 'Settings', 'quake-dashboard' ),
			__( 'Settings', 'quake-dashboard' ),
			'manage_options',
			'quake-dashboard-settings',
			array( $this->settings, 'render_settings_page' )
		);
	}

	/**
	 * Renders the admin dashboard page.
	 */
	public function render_admin_page() {
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Earthquake Monitor', 'quake-dashboard' ) . '</h1>';
		echo $this->renderer->render_dashboard(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	/**
	 * Renders the [quake_dashboard] shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Dashboard HTML.
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'min_magnitude' => '',
				'time_range'    => '',
				'limit'         => '',
			),
			$atts,
			'quake_dashboard'
		);

		return $this->renderer->render_dashboard( $atts );
	}

	/**
	 * Enqueues frontend scripts and styles.
	 */
	public function enqueue_frontend_assets() {
		global $post;

		if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'quake_dashboard' ) ) {
			return;
		}

		$this->enqueue_shared_assets();
	}

	/**
	 * Enqueues admin scripts and styles.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( 'toplevel_page_quake-dashboard' !== $hook_suffix ) {
			return;
		}

		$this->enqueue_shared_assets();
	}

	/**
	 * Enqueues shared CSS and JS assets.
	 */
	private function enqueue_shared_assets() {
		wp_enqueue_style(
			'quake-dashboard',
			QUAKE_DASHBOARD_PLUGIN_URL . 'assets/css/dashboard.css',
			array(),
			QUAKE_DASHBOARD_VERSION
		);

		wp_enqueue_script(
			'quake-dashboard',
			QUAKE_DASHBOARD_PLUGIN_URL . 'assets/js/dashboard.js',
			array( 'jquery' ),
			QUAKE_DASHBOARD_VERSION,
			true
		);

		wp_localize_script(
			'quake-dashboard',
			'quakeDashboard',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'quake_dashboard_nonce' ),
				'refreshInterval' => 5 * 60 * 1000,
				'i18n'            => array(
					'loading'    => __( 'Loading earthquake data...', 'quake-dashboard' ),
					'error'      => __( 'Failed to load data. Retrying...', 'quake-dashboard' ),
					'lastUpdate' => __( 'Last updated:', 'quake-dashboard' ),
				),
			)
		);
	}

	/**
	 * Handles the AJAX refresh request.
	 */
	public function ajax_refresh() {
		check_ajax_referer( 'quake_dashboard_nonce', 'nonce' );

		$html = $this->renderer->render_dashboard();

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Runs on plugin activation.
	 */
	public function activate() {
		$defaults = array(
			'min_magnitude'  => '2.5',
			'time_range'     => 'day',
			'max_results'    => 20,
			'cache_duration' => 15,
		);

		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( 'quake_dashboard_' . $key ) ) {
				add_option( 'quake_dashboard_' . $key, $value );
			}
		}
	}

	/**
	 * Runs on plugin deactivation.
	 */
	public function deactivate() {
		delete_transient( 'quake_dashboard_data' );
	}
}

Quake_Dashboard::get_instance();
