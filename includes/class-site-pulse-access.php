<?php
/**
 * Who may read reports over REST.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a role that can read Site Pulse reports and do nothing else.
 *
 * An Application Password can do everything its user can. If a central tool polled
 * each site as an administrator, one leak would hand over every site.
 */
class Site_Pulse_Access {

	const ROLE           = 'site_pulse_monitor';
	const CAPABILITY     = 'view_site_pulse';
	const VERSION_OPTION = 'site_pulse_version';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'install' ) );
	}

	/**
	 * Add the role once per version. Roles are stored in the database, so this
	 * shouldn't run on every request.
	 */
	public function install(): void {
		if ( get_option( self::VERSION_OPTION ) === SITE_PULSE_VERSION ) {
			return;
		}
		add_role( self::ROLE, __( 'Site Pulse Monitor', 'site-pulse' ), array( self::CAPABILITY => true ) );
		update_option( self::VERSION_OPTION, SITE_PULSE_VERSION );
	}

	/**
	 * Whether the current user may read reports.
	 */
	public static function can_view(): bool {
		return current_user_can( 'manage_options' ) || current_user_can( self::CAPABILITY ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
	}
}
