<?php
/**
 * Plugin options: defaults, reading and sanitizing.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one option, stored as an array.
 */
class Site_Pulse_Settings {

	const OPTION = 'site_pulse_settings';
	const GROUP  = 'site_pulse';

	/**
	 * Allowed check frequencies. These are WordPress's built-in cron schedule names.
	 */
	const FREQUENCIES = array( 'hourly', 'twicedaily', 'daily', 'weekly' );

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Tell the Settings API about the option. options.php then handles the nonce,
	 * the capability check and saving, and runs sanitize() on the way in.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Default values.
	 */
	public static function defaults(): array {
		return array(
			'alerts_enabled'   => false,
			'alert_email'      => '', // Empty means "use the site admin email".
			'frequency'        => 'daily',
			'update_threshold' => 1,
			'min_php'          => '8.3',
			'history_limit'    => 30,
		);
	}

	/**
	 * Read the settings, filling any gaps with defaults.
	 */
	public function all(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Where alerts go.
	 */
	public function alert_email(): string {
		$email = $this->all()['alert_email'];
		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Clean submitted values. Invalid ones keep their previous value.
	 *
	 * @param mixed $input Raw form input.
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = $this->all();

		// An unticked checkbox isn't submitted at all, so "missing" means off.
		$clean['alerts_enabled'] = ! empty( $input['alerts_enabled'] );

		if ( isset( $input['alert_email'] ) ) {
			$raw   = trim( (string) $input['alert_email'] );
			$email = sanitize_email( $raw );
			if ( '' === $raw || is_email( $email ) ) {
				$clean['alert_email'] = $email;
			} else {
				$this->error( 'alert_email', __( 'The alert email address is not valid, so it was not changed.', 'site-pulse' ) );
			}
		}

		if ( isset( $input['frequency'] ) && in_array( $input['frequency'], self::FREQUENCIES, true ) ) {
			$clean['frequency'] = $input['frequency'];
		}

		if ( isset( $input['update_threshold'] ) ) {
			$clean['update_threshold'] = min( 100, max( 1, absint( $input['update_threshold'] ) ) );
		}

		if ( isset( $input['min_php'] ) ) {
			$version = trim( (string) $input['min_php'] );
			if ( preg_match( '/^\d{1,2}\.\d{1,2}(\.\d{1,3})?$/', $version ) ) {
				$clean['min_php'] = $version;
			} else {
				$this->error( 'min_php', __( 'The minimum PHP version must look like 8.3, so it was not changed.', 'site-pulse' ) );
			}
		}

		if ( isset( $input['history_limit'] ) ) {
			$clean['history_limit'] = min( 365, max( 1, absint( $input['history_limit'] ) ) );
		}

		return $clean;
	}

	/**
	 * Show a message on the settings page.
	 *
	 * @param string $code    Field the message is about.
	 * @param string $message Text to show.
	 */
	private function error( string $code, string $message ): void {
		add_settings_error( self::OPTION, 'site_pulse_' . $code, $message );
	}
}
