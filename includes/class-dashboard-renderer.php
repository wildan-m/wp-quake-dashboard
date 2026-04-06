<?php
/**
 * Dashboard renderer.
 *
 * @package Quake_Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the earthquake dashboard HTML.
 */
class Quake_Dashboard_Renderer {

	/**
	 * API client instance.
	 *
	 * @var Quake_Dashboard_API_Client
	 */
	private $api_client;

	/**
	 * Constructor.
	 *
	 * @param Quake_Dashboard_API_Client $api_client API client instance.
	 */
	public function __construct( Quake_Dashboard_API_Client $api_client ) {
		$this->api_client = $api_client;
	}

	/**
	 * Renders the full dashboard.
	 *
	 * @param array $atts Optional shortcode attributes for parameter overrides.
	 * @return string Dashboard HTML.
	 */
	public function render_dashboard( $atts = array() ) {
		$earthquakes = $this->api_client->fetch_earthquakes( $atts );

		ob_start();
		?>
		<div class="quake-dashboard" id="quake-dashboard">
			<div class="quake-dashboard__header">
				<div class="quake-dashboard__title-group">
					<h2 class="quake-dashboard__title">
						<?php esc_html_e( 'Recent Earthquakes', 'quake-dashboard' ); ?>
					</h2>
					<span class="quake-dashboard__status" id="quake-status">
						<span class="quake-dashboard__status-dot"></span>
						<?php esc_html_e( 'Live', 'quake-dashboard' ); ?>
					</span>
				</div>
				<div class="quake-dashboard__meta">
					<span class="quake-dashboard__last-updated" id="quake-last-updated">
						<?php
						printf(
							/* translators: %s: formatted time */
							esc_html__( 'Updated %s', 'quake-dashboard' ),
							esc_html( current_time( 'H:i:s' ) )
						);
						?>
					</span>
					<button type="button" class="quake-dashboard__refresh-btn" id="quake-refresh-btn" title="<?php esc_attr_e( 'Refresh now', 'quake-dashboard' ); ?>">
						&#8635;
					</button>
				</div>
			</div>

			<div class="quake-dashboard__loading" id="quake-loading" style="display:none;">
				<div class="quake-dashboard__spinner"></div>
				<span><?php esc_html_e( 'Loading earthquake data...', 'quake-dashboard' ); ?></span>
			</div>

			<div class="quake-dashboard__content" id="quake-content">
				<?php
				if ( is_wp_error( $earthquakes ) ) {
					$this->render_error( $earthquakes->get_error_message() );
				} elseif ( empty( $earthquakes ) ) {
					$this->render_empty();
				} else {
					$this->render_table( $earthquakes );
				}
				?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renders the earthquake data table.
	 *
	 * @param array $earthquakes Parsed earthquake records.
	 */
	private function render_table( $earthquakes ) {
		?>
		<div class="quake-dashboard__table-wrap">
			<table class="quake-dashboard__table">
				<thead>
					<tr>
						<th class="quake-dashboard__th quake-dashboard__th--sortable" data-sort="magnitude">
							<?php esc_html_e( 'Mag', 'quake-dashboard' ); ?>
							<span class="quake-dashboard__sort-icon">&#8597;</span>
						</th>
						<th class="quake-dashboard__th">
							<?php esc_html_e( 'Location', 'quake-dashboard' ); ?>
						</th>
						<th class="quake-dashboard__th quake-dashboard__th--sortable" data-sort="time">
							<?php esc_html_e( 'Time (UTC)', 'quake-dashboard' ); ?>
							<span class="quake-dashboard__sort-icon">&#8597;</span>
						</th>
						<th class="quake-dashboard__th">
							<?php esc_html_e( 'Depth', 'quake-dashboard' ); ?>
						</th>
						<th class="quake-dashboard__th quake-dashboard__th--actions">
							<?php esc_html_e( 'Details', 'quake-dashboard' ); ?>
						</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $earthquakes as $quake ) : ?>
						<tr class="quake-dashboard__row" data-magnitude="<?php echo esc_attr( $quake['magnitude'] ); ?>" data-time="<?php echo esc_attr( $quake['time'] ); ?>">
							<td class="quake-dashboard__td quake-dashboard__td--magnitude">
								<?php echo $this->render_magnitude_badge( $quake['magnitude'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</td>
							<td class="quake-dashboard__td quake-dashboard__td--location">
								<?php echo esc_html( $quake['location'] ); ?>
								<?php if ( $quake['tsunami'] ) : ?>
									<span class="quake-dashboard__tsunami-flag" title="<?php esc_attr_e( 'Tsunami warning', 'quake-dashboard' ); ?>">&#127754;</span>
								<?php endif; ?>
							</td>
							<td class="quake-dashboard__td quake-dashboard__td--time">
								<time datetime="<?php echo esc_attr( gmdate( 'c', $quake['time'] / 1000 ) ); ?>">
									<?php echo esc_html( gmdate( 'M j, H:i', $quake['time'] / 1000 ) ); ?>
								</time>
							</td>
							<td class="quake-dashboard__td quake-dashboard__td--depth">
								<?php
								printf(
									/* translators: %s: depth value */
									esc_html__( '%s km', 'quake-dashboard' ),
									esc_html( number_format( $quake['depth'], 1 ) )
								);
								?>
							</td>
							<td class="quake-dashboard__td quake-dashboard__td--actions">
								<a href="<?php echo esc_url( $quake['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="quake-dashboard__detail-link">
									<?php esc_html_e( 'USGS', 'quake-dashboard' ); ?> &rarr;
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders a color-coded magnitude badge.
	 *
	 * @param float $magnitude Earthquake magnitude.
	 * @return string Badge HTML.
	 */
	private function render_magnitude_badge( $magnitude ) {
		if ( $magnitude < 3.0 ) {
			$severity = 'low';
		} elseif ( $magnitude < 5.0 ) {
			$severity = 'moderate';
		} elseif ( $magnitude < 6.5 ) {
			$severity = 'high';
		} else {
			$severity = 'critical';
		}

		return sprintf(
			'<span class="quake-dashboard__magnitude quake-dashboard__magnitude--%s">%s</span>',
			esc_attr( $severity ),
			esc_html( number_format( $magnitude, 1 ) )
		);
	}

	/**
	 * Renders an error message.
	 *
	 * @param string $message Error message.
	 */
	private function render_error( $message ) {
		printf(
			'<div class="quake-dashboard__notice quake-dashboard__notice--error"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	/**
	 * Renders the empty state.
	 */
	private function render_empty() {
		echo '<div class="quake-dashboard__notice quake-dashboard__notice--info">';
		echo '<p>' . esc_html__( 'No earthquakes match the current filter criteria.', 'quake-dashboard' ) . '</p>';
		echo '</div>';
	}
}
