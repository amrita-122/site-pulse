<?php
/**
 * Plugin Name:       Site Pulse
 * Description:       Maintenance monitor: versions, pending updates and debug status on the dashboard, over REST and by email.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Amrita Sood
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       site-pulse
 *
 * @package Site_Pulse
 */

// Block direct access to this file (e.g. visiting the URL directly).
defined( 'ABSPATH' ) || exit;

define( 'SITE_PULSE_VERSION', '1.0.0' );
define( 'SITE_PULSE_FILE', __FILE__ );
define( 'SITE_PULSE_DIR', plugin_dir_path( __FILE__ ) );

require_once SITE_PULSE_DIR . 'includes/class-site-pulse-settings.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-status.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-checks.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-history.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-monitor.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-access.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-rest.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-dashboard.php';
require_once SITE_PULSE_DIR . 'includes/class-site-pulse-admin.php';

// Wire things up once all plugins are loaded. Each class attaches its own hooks in register().
add_action(
	'plugins_loaded',
	function () {
		$settings = new Site_Pulse_Settings();
		$history  = new Site_Pulse_History();
		$monitor  = new Site_Pulse_Monitor(
			new Site_Pulse_Status(),
			new Site_Pulse_Checks( $settings ),
			$history,
			$settings
		);

		$history->register();
		$monitor->register();
		( new Site_Pulse_Access() )->register();
		( new Site_Pulse_REST( $monitor, $history ) )->register();

		if ( is_admin() ) {
			$settings->register();
			( new Site_Pulse_Dashboard( $monitor ) )->register();
			( new Site_Pulse_Admin( $settings, $monitor, $history ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once SITE_PULSE_DIR . 'includes/class-site-pulse-cli.php';
			WP_CLI::add_command( 'site-pulse', new Site_Pulse_CLI( $monitor ) );
		}
	}
);

register_deactivation_hook( __FILE__, array( 'Site_Pulse_Monitor', 'deactivate' ) );
