<?php
/**
 * REST API: lets a central tool poll this site.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds /wp-json/site-pulse/v1/status and /wp-json/site-pulse/v1/history.
 */
class Site_Pulse_REST {

	const ROUTE_NAMESPACE = 'site-pulse/v1';

	/**
	 * Builds reports.
	 *
	 * @var Site_Pulse_Monitor
	 */
	private Site_Pulse_Monitor $monitor;

	/**
	 * Log of past reports.
	 *
	 * @var Site_Pulse_History
	 */
	private Site_Pulse_History $history;

	/**
	 * Constructor.
	 *
	 * @param Site_Pulse_Monitor $monitor Builds reports.
	 * @param Site_Pulse_History $history Log of past reports.
	 */
	public function __construct( Site_Pulse_Monitor $monitor, Site_Pulse_History $history ) {
		$this->monitor = $monitor;
		$this->history = $history;
	}

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the routes. WordPress answers 401 or 403 itself when permission_callback is false.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( 'Site_Pulse_Access', 'can_view' ),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/history',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_history' ),
				'permission_callback' => array( 'Site_Pulse_Access', 'can_view' ),
				'args'                => array(
					'per_page' => array(
						'description' => __( 'How many past reports to return.', 'site-pulse' ),
						'type'        => 'integer',
						'default'     => 10,
						'minimum'     => 1,
						'maximum'     => 100,
					),
				),
			)
		);
	}

	/**
	 * Current report.
	 */
	public function get_status(): WP_REST_Response {
		return rest_ensure_response( $this->monitor->get_report() );
	}

	/**
	 * Past reports, newest first.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public function get_history( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( $this->history->recent( $request['per_page'] ) );
	}
}
