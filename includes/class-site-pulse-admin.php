<?php
/**
 * Settings page, history table and the "Check now" button.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds Settings > Site Pulse.
 */
class Site_Pulse_Admin {

	const PAGE   = 'site-pulse';
	const ACTION = 'site_pulse_run';

	/**
	 * Plugin settings.
	 *
	 * @var Site_Pulse_Settings
	 */
	private Site_Pulse_Settings $settings;

	/**
	 * Runs checks.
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
	 * @param Site_Pulse_Settings $settings Plugin settings.
	 * @param Site_Pulse_Monitor  $monitor  Runs checks.
	 * @param Site_Pulse_History  $history  Log of past reports.
	 */
	public function __construct( Site_Pulse_Settings $settings, Site_Pulse_Monitor $monitor, Site_Pulse_History $history ) {
		$this->settings = $settings;
		$this->monitor  = $monitor;
		$this->history  = $history;
	}

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'add_fields' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_run' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITE_PULSE_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Address of the settings page.
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Add the page under Settings. WordPress enforces the capability.
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Site Pulse', 'site-pulse' ),
			__( 'Site Pulse', 'site-pulse' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Load the stylesheet, only on the two screens that use it.
	 *
	 * @param string $hook_suffix Identifier of the current admin screen.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( in_array( $hook_suffix, array( 'index.php', 'settings_page_' . self::PAGE ), true ) ) {
			wp_enqueue_style( 'site-pulse-admin', plugins_url( 'assets/admin.css', SITE_PULSE_FILE ), array(), SITE_PULSE_VERSION );
		}
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 */
	public function add_settings_link( $links ): array {
		$link = sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'site-pulse' ) );
		return array_merge( array( $link ), (array) $links );
	}

	/**
	 * Describe the form to the Settings API.
	 */
	public function add_fields(): void {
		add_settings_section( 'site_pulse_main', '', '__return_null', self::PAGE );

		$fields = array(
			'alerts_enabled'   => array(
				'label' => __( 'Email alerts', 'site-pulse' ),
				'type'  => 'checkbox',
				'help'  => __( 'Email me when a check finds a new issue, and when all issues are fixed.', 'site-pulse' ),
			),
			'alert_email'      => array(
				'label' => __( 'Send alerts to', 'site-pulse' ),
				'type'  => 'email',
				'attrs' => array( 'placeholder' => get_option( 'admin_email' ) ),
				'help'  => __( 'Leave empty to use the site admin email.', 'site-pulse' ),
			),
			'frequency'        => array(
				'label' => __( 'Check frequency', 'site-pulse' ),
				'type'  => 'select',
			),
			'update_threshold' => array(
				'label' => __( 'Update threshold', 'site-pulse' ),
				'type'  => 'number',
				'attrs' => array(
					'min' => 1,
					'max' => 100,
				),
				'help'  => __( 'Report an issue when at least this many plugin and theme updates are pending.', 'site-pulse' ),
			),
			'min_php'          => array(
				'label' => __( 'Minimum PHP version', 'site-pulse' ),
				'type'  => 'text',
				'help'  => __( 'Report an issue when the server runs anything older.', 'site-pulse' ),
			),
			'history_limit'    => array(
				'label' => __( 'Checks to keep', 'site-pulse' ),
				'type'  => 'number',
				'attrs' => array(
					'min' => 1,
					'max' => 365,
				),
				'help'  => __( 'Older checks are deleted from the history.', 'site-pulse' ),
			),
		);

		foreach ( $fields as $key => $field ) {
			add_settings_field(
				'site_pulse_' . $key,
				$field['label'],
				array( $this, 'render_field' ),
				self::PAGE,
				'site_pulse_main',
				$field + array(
					'key'       => $key,
					'label_for' => 'site_pulse_' . $key,
				)
			);
		}
	}

	/**
	 * Print one form field.
	 *
	 * @param array $field Field description from add_fields().
	 */
	public function render_field( array $field ): void {
		$value   = $this->settings->all()[ $field['key'] ];
		$id      = $field['label_for'];
		$name    = Site_Pulse_Settings::OPTION . '[' . $field['key'] . ']';
		$help    = $field['help'] ?? '';
		$help_id = $id . '_help';

		if ( 'select' === $field['type'] ) {
			$labels = array(
				'hourly'     => __( 'Hourly', 'site-pulse' ),
				'twicedaily' => __( 'Twice a day', 'site-pulse' ),
				'daily'      => __( 'Daily', 'site-pulse' ),
				'weekly'     => __( 'Weekly', 'site-pulse' ),
			);
			printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
			foreach ( Site_Pulse_Settings::FREQUENCIES as $frequency ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $frequency ), selected( $value, $frequency, false ), esc_html( $labels[ $frequency ] ) );
			}
			echo '</select>';
		} elseif ( 'checkbox' === $field['type'] ) {
			printf( '<input type="checkbox" id="%s" name="%s" value="1" aria-describedby="%s"%s>', esc_attr( $id ), esc_attr( $name ), esc_attr( $help_id ), checked( $value, true, false ) );
		} else {
			printf(
				'<input type="%s" id="%s" name="%s" value="%s" class="%s" aria-describedby="%s"',
				esc_attr( $field['type'] ),
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				'email' === $field['type'] ? 'regular-text' : 'small-text',
				esc_attr( $help_id )
			);
			foreach ( $field['attrs'] ?? array() as $attr => $attr_value ) {
				printf( ' %s="%s"', esc_attr( $attr ), esc_attr( (string) $attr_value ) );
			}
			echo '>';
		}

		if ( $help ) {
			printf( '<p class="description" id="%s">%s</p>', esc_attr( $help_id ), esc_html( $help ) );
		}
	}

	/**
	 * Handle the "Check now" button.
	 */
	public function handle_run(): void {
		// Capability first, then the nonce, which proves the click came from our own form (CSRF protection).
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'site-pulse' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$this->monitor->refresh_and_run();

		// Redirect, so reloading the page doesn't run the check again.
		wp_safe_redirect( add_query_arg( 'site-pulse-checked', '1', self::url() ) );
		exit;
	}

	/**
	 * Print the settings page.
	 */
	public function render_page(): void {
		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html( get_admin_page_title() ) );

		// Only decides whether to show a message, so it needs no nonce.
		if ( isset( $_GET['site-pulse-checked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Check finished.', 'site-pulse' ) );
		}

		printf( '<form action="%s" method="post">', esc_url( admin_url( 'options.php' ) ) );
		settings_fields( Site_Pulse_Settings::GROUP );
		do_settings_sections( self::PAGE );
		submit_button();
		echo '</form>';

		printf( '<h2>%s</h2>', esc_html__( 'History', 'site-pulse' ) );
		printf( '<form action="%s" method="post">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( self::ACTION ) );
		wp_nonce_field( self::ACTION );
		submit_button( __( 'Check now', 'site-pulse' ), 'secondary', 'submit', true, array( 'id' => 'site-pulse-run' ) );
		echo '</form>';

		$this->render_history();
		echo '</div>';
	}

	/**
	 * Print the table of recent checks.
	 */
	private function render_history(): void {
		$reports = $this->history->recent( 20 );
		if ( ! $reports ) {
			printf( '<p>%s</p>', esc_html__( 'No checks yet. The first one runs within a few minutes, or use the button above.', 'site-pulse' ) );
			return;
		}

		printf(
			'<table class="widefat striped site-pulse-history"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>',
			esc_html__( 'Checked', 'site-pulse' ),
			esc_html__( 'Status', 'site-pulse' ),
			esc_html__( 'Issues', 'site-pulse' )
		);
		foreach ( $reports as $report ) {
			$messages = wp_list_pluck( $report['issues'], 'message' );
			$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

			printf( '<tr><td>%s</td><td>', esc_html( wp_date( $format, strtotime( $report['generated_at'] ) ) ) );
			Site_Pulse_Dashboard::render_badge( $report['status'] );
			printf( '</td><td>%s</td></tr>', $messages ? esc_html( implode( ' ', $messages ) ) : '&mdash;' );
		}
		echo '</tbody></table>';
	}
}
