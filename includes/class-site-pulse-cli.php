<?php
/**
 * WP-CLI commands.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reports on the health of this site.
 */
class Site_Pulse_CLI {

	/**
	 * Runs checks.
	 *
	 * @var Site_Pulse_Monitor
	 */
	private Site_Pulse_Monitor $monitor;

	/**
	 * Constructor.
	 *
	 * @param Site_Pulse_Monitor $monitor Runs checks.
	 */
	public function __construct( Site_Pulse_Monitor $monitor ) {
		$this->monitor = $monitor;
	}

	/**
	 * Show the current status without saving it.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp site-pulse status --format=json
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Named options.
	 */
	public function status( $args, $assoc_args ): void {
		$this->output( $this->monitor->get_report(), $assoc_args['format'] ?? 'text' );
	}

	/**
	 * Fetch fresh update data, then run a full check: save it to the history and send any alert.
	 *
	 * ## EXAMPLES
	 *
	 *     wp site-pulse check
	 */
	public function check(): void {
		$this->output( $this->monitor->refresh_and_run(), 'text' );
	}

	/**
	 * Print a report.
	 *
	 * @param array  $report Output of Site_Pulse_Monitor::get_report().
	 * @param string $format Either text or json.
	 */
	private function output( array $report, string $format ): void {
		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		foreach ( $report['snapshot'] as $field => $value ) {
			if ( is_bool( $value ) ) {
				$value = $value ? 'yes' : 'no';
			} elseif ( is_array( $value ) ) {
				continue; // Nested details are in the JSON output.
			}
			WP_CLI::line( sprintf( '%-20s %s', $field, $value ) );
		}

		WP_CLI::line( '' );
		foreach ( $report['issues'] as $issue ) {
			WP_CLI::line( sprintf( '[%s] %s', $issue['severity'], $issue['message'] ) );
		}
		WP_CLI::line( 'Status: ' . $report['status'] );
	}
}
