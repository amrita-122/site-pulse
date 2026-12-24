<?php
/**
 * Rules: turns a snapshot into a list of issues.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides what in a snapshot needs attention.
 */
class Site_Pulse_Checks {

	/**
	 * Update data older than this is reported as unreliable.
	 */
	const STALE_AFTER = 3 * DAY_IN_SECONDS;

	/**
	 * Plugin settings.
	 *
	 * @var Site_Pulse_Settings
	 */
	private Site_Pulse_Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Site_Pulse_Settings $settings Plugin settings.
	 */
	public function __construct( Site_Pulse_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * List the issues in a snapshot. Each has a code, a severity and a message.
	 *
	 * @param array $snapshot Output of Site_Pulse_Status::get_snapshot().
	 */
	public function evaluate( array $snapshot ): array {
		$settings = $this->settings->all();
		$issues   = array();

		if ( $snapshot['core_update'] ) {
			/* translators: %s: version number. */
			$issues[] = $this->issue( 'core_update', 'warning', sprintf( __( 'WordPress %s is available.', 'site-pulse' ), $snapshot['core_update'] ) );
		}

		$pending = $snapshot['plugin_updates'] + $snapshot['theme_updates'];
		if ( $pending >= $settings['update_threshold'] ) {
			$issues[] = $this->issue(
				'extension_updates',
				'warning',
				/* translators: %d: number of updates. */
				sprintf( _n( '%d plugin or theme update is pending.', '%d plugin and theme updates are pending.', $pending, 'site-pulse' ), $pending )
			);
		}

		if ( time() - $snapshot['updates_checked_at'] > self::STALE_AFTER ) {
			$issues[] = $this->issue( 'updates_stale', 'warning', __( 'WordPress has not checked for updates recently, so update counts may be wrong. WP-Cron may not be running.', 'site-pulse' ) );
		}

		if ( version_compare( $snapshot['php_version'], $settings['min_php'], '<' ) ) {
			$issues[] = $this->issue(
				'php_version',
				'warning',
				/* translators: 1: installed PHP version, 2: minimum PHP version. */
				sprintf( __( 'PHP %1$s is older than the minimum of %2$s.', 'site-pulse' ), $snapshot['php_version'], $settings['min_php'] )
			);
		}

		// Debug mode and plain HTTP are normal on a development machine.
		if ( ! in_array( $snapshot['environment'], array( 'local', 'development' ), true ) ) {
			if ( $snapshot['debug_display'] ) {
				$issues[] = $this->issue( 'debug_display', 'critical', __( 'PHP errors are being shown to visitors (WP_DEBUG_DISPLAY is on).', 'site-pulse' ) );
			} elseif ( $snapshot['debug_enabled'] ) {
				$issues[] = $this->issue( 'debug_enabled', 'warning', __( 'Debug mode is on for a live site.', 'site-pulse' ) );
			}

			if ( ! $snapshot['https'] ) {
				$issues[] = $this->issue( 'no_https', 'critical', __( 'The site address does not use HTTPS.', 'site-pulse' ) );
			}
		}

		/**
		 * Filters the issues, so other code can add its own checks.
		 *
		 * @param array $issues   List of arrays with 'code', 'severity' (warning|critical) and 'message'.
		 * @param array $snapshot The snapshot being judged.
		 */
		$filtered = apply_filters( 'site_pulse_issues', $issues, $snapshot );

		return is_array( $filtered ) ? array_values( $filtered ) : $issues;
	}

	/**
	 * Sum up issues as one word: ok, warning or critical.
	 *
	 * @param array $issues Output of evaluate().
	 */
	public static function overall( array $issues ): string {
		if ( in_array( 'critical', wp_list_pluck( $issues, 'severity' ), true ) ) {
			return 'critical';
		}
		return $issues ? 'warning' : 'ok';
	}

	/**
	 * Build one issue.
	 *
	 * @param string $code     Stable identifier, safe for other tools to match on.
	 * @param string $severity Either warning or critical.
	 * @param string $message  Text for people.
	 */
	private function issue( string $code, string $severity, string $message ): array {
		return array(
			'code'     => $code,
			'severity' => $severity,
			'message'  => $message,
		);
	}
}
