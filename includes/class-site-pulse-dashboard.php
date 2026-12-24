<?php
/**
 * Dashboard widget.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows the current report on the main admin screen.
 */
class Site_Pulse_Dashboard {

	/**
	 * Builds reports.
	 *
	 * @var Site_Pulse_Monitor
	 */
	private Site_Pulse_Monitor $monitor;

	/**
	 * Constructor.
	 *
	 * @param Site_Pulse_Monitor $monitor Builds reports.
	 */
	public function __construct( Site_Pulse_Monitor $monitor ) {
		$this->monitor = $monitor;
	}

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
	}

	/**
	 * Add the widget.
	 */
	public function add_widget(): void {
		// Capability check: only admins see site internals.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'site_pulse_widget',
			__( 'Site Pulse', 'site-pulse' ),
			array( $this, 'render' )
		);
	}

	/**
	 * Print the widget.
	 */
	public function render(): void {
		$report = $this->monitor->get_report();
		$s      = $report['snapshot'];

		$wordpress = $s['wp_version'];
		if ( $s['core_update'] ) {
			/* translators: 1: installed version, 2: available version. */
			$wordpress = sprintf( __( '%1$s (%2$s available)', 'site-pulse' ), $s['wp_version'], $s['core_update'] );
		}

		$debug = __( 'Off', 'site-pulse' );
		if ( $s['debug_enabled'] ) {
			$debug = $s['debug_display'] ? __( 'On, errors shown on pages', 'site-pulse' ) : __( 'On', 'site-pulse' );
		}

		$checked = __( 'Never', 'site-pulse' );
		if ( $s['updates_checked_at'] ) {
			/* translators: %s: length of time, such as "5 minutes". */
			$checked = sprintf( __( '%s ago', 'site-pulse' ), human_time_diff( $s['updates_checked_at'] ) );
		}

		$rows = array(
			__( 'WordPress', 'site-pulse' )            => $wordpress,
			__( 'PHP', 'site-pulse' )                  => $s['php_version'],
			__( 'Environment', 'site-pulse' )          => $s['environment'],
			__( 'Plugin updates', 'site-pulse' )       => $s['plugin_updates'],
			__( 'Theme updates', 'site-pulse' )        => $s['theme_updates'],
			__( 'Updates last checked', 'site-pulse' ) => $checked,
			__( 'Active plugins', 'site-pulse' )       => $s['active_plugins'],
			__( 'Debug mode', 'site-pulse' )           => $debug,
			__( 'HTTPS', 'site-pulse' )                => $s['https'] ? __( 'Yes', 'site-pulse' ) : __( 'No', 'site-pulse' ),
		);

		echo '<p>';
		self::render_badge( $report['status'] );
		echo '</p>';

		if ( $report['issues'] ) {
			echo '<ul class="site-pulse-issues">';
			foreach ( $report['issues'] as $issue ) {
				printf( '<li>%s</li>', esc_html( $issue['message'] ) );
			}
			echo '</ul>';
		}

		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $label => $value ) {
			// Escape everything at output time.
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( (string) $value ) );
		}
		echo '</tbody></table>';

		printf(
			'<p><a href="%s">%s</a></p>',
			esc_url( Site_Pulse_Admin::url() ),
			esc_html__( 'Settings and history', 'site-pulse' )
		);
	}

	/**
	 * Print a coloured status label.
	 *
	 * @param string $status One of ok, warning or critical.
	 */
	public static function render_badge( string $status ): void {
		$labels = array(
			'ok'       => __( 'All good', 'site-pulse' ),
			'warning'  => __( 'Needs attention', 'site-pulse' ),
			'critical' => __( 'Critical', 'site-pulse' ),
		);
		printf(
			'<span class="site-pulse-badge site-pulse-badge--%s">%s</span>',
			esc_attr( $status ),
			esc_html( $labels[ $status ] ?? $status )
		);
	}
}
