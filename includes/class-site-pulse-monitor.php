<?php
/**
 * Runs checks, on demand and on a schedule, and sends alerts.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ties the data, rules, history and email together.
 */
class Site_Pulse_Monitor {

	const CRON_HOOK    = 'site_pulse_check';
	const ALERT_OPTION = 'site_pulse_alerted';

	/**
	 * Data layer.
	 *
	 * @var Site_Pulse_Status
	 */
	private Site_Pulse_Status $status;

	/**
	 * Rules.
	 *
	 * @var Site_Pulse_Checks
	 */
	private Site_Pulse_Checks $checks;

	/**
	 * Log of past reports.
	 *
	 * @var Site_Pulse_History
	 */
	private Site_Pulse_History $history;

	/**
	 * Plugin settings.
	 *
	 * @var Site_Pulse_Settings
	 */
	private Site_Pulse_Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Site_Pulse_Status   $status   Data layer.
	 * @param Site_Pulse_Checks   $checks   Rules.
	 * @param Site_Pulse_History  $history  Log of past reports.
	 * @param Site_Pulse_Settings $settings Plugin settings.
	 */
	public function __construct( Site_Pulse_Status $status, Site_Pulse_Checks $checks, Site_Pulse_History $history, Site_Pulse_Settings $settings ) {
		$this->status   = $status;
		$this->checks   = $checks;
		$this->history  = $history;
		$this->settings = $settings;
	}

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run' ) );
	}

	/**
	 * Make sure the check is scheduled at the chosen frequency. Running this on every
	 * request covers activation, a changed setting and a lost cron entry all at once.
	 */
	public function schedule(): void {
		$frequency = $this->settings->all()['frequency'];
		if ( wp_get_schedule( self::CRON_HOOK ) !== $frequency ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			wp_schedule_event( time() + MINUTE_IN_SECONDS, $frequency, self::CRON_HOOK );
		}
	}

	/**
	 * Remove the scheduled check when the plugin is deactivated.
	 *
	 * @param bool $network_wide Whether it is being deactivated for a whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! is_multisite() || ! $network_wide ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			wp_clear_scheduled_hook( self::CRON_HOOK );
			restore_current_blog();
		}
	}

	/**
	 * Describe the site right now, without saving anything.
	 */
	public function get_report(): array {
		$snapshot = $this->status->get_snapshot();
		$issues   = $this->checks->evaluate( $snapshot );

		return array(
			'site'         => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'          => home_url(),
			'generated_at' => gmdate( 'c' ),
			'status'       => Site_Pulse_Checks::overall( $issues ),
			'issues'       => $issues,
			'snapshot'     => $snapshot,
		);
	}

	/**
	 * Run a full check: save the report to the log and email if something new is wrong.
	 */
	public function run(): array {
		$report   = $this->get_report();
		$settings = $this->settings->all();

		$this->history->record( $report, $settings['history_limit'] );
		if ( $settings['alerts_enabled'] ) {
			$this->alert( $report );
		}

		return $report;
	}

	/**
	 * Fetch fresh update data from WordPress.org, then run a full check.
	 */
	public function refresh_and_run(): array {
		$this->status->refresh_updates();
		return $this->run();
	}

	/**
	 * Email when a new issue appears, and once more when everything is fixed.
	 * An issue that was already reported doesn't trigger another email.
	 *
	 * @param array $report Output of get_report().
	 */
	private function alert( array $report ): void {
		$codes    = wp_list_pluck( $report['issues'], 'code' );
		$previous = (array) get_option( self::ALERT_OPTION, array() );
		$is_new   = (bool) array_diff( $codes, $previous );
		$is_fixed = ! $codes && $previous;

		// If the email can't be sent, leave the record alone so the next check tries again.
		if ( ( $is_new || $is_fixed ) && ! $this->send( $report ) ) {
			return;
		}

		update_option( self::ALERT_OPTION, $codes, false );
	}

	/**
	 * Send the alert email.
	 *
	 * @param array $report Output of get_report().
	 */
	private function send( array $report ): bool {
		if ( $report['issues'] ) {
			/* translators: 1: site name, 2: number of issues. */
			$subject = sprintf( _n( '[%1$s] %2$d issue needs attention', '[%1$s] %2$d issues need attention', count( $report['issues'] ), 'site-pulse' ), $report['site'], count( $report['issues'] ) );
		} else {
			/* translators: %s: site name. */
			$subject = sprintf( __( '[%s] All issues resolved', 'site-pulse' ), $report['site'] );
		}

		$lines = array( $report['url'], '' );
		foreach ( $report['issues'] as $issue ) {
			$lines[] = sprintf( '- [%s] %s', strtoupper( $issue['severity'] ), $issue['message'] );
		}
		if ( ! $report['issues'] ) {
			$lines[] = __( 'The latest check found no problems.', 'site-pulse' );
		}

		if ( $report['snapshot']['pending_updates'] ) {
			$lines[] = '';
			$lines[] = __( 'Pending plugin and theme updates:', 'site-pulse' );
			foreach ( $report['snapshot']['pending_updates'] as $update ) {
				$lines[] = sprintf( '- %s: %s -> %s', $update['name'], $update['from'], $update['to'] );
			}
		}

		$lines[] = '';
		$lines[] = admin_url( 'update-core.php' );

		return wp_mail( $this->settings->alert_email(), $subject, implode( "\n", $lines ) );
	}
}
