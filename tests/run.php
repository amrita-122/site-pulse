<?php
/**
 * Tests. See "Tests and linting" in README.md for how to run them.
 *
 * Everything happens in a database transaction that is rolled back at the end, so
 * your local settings and history are left alone.
 *
 * @package Site_Pulse
 */

defined( 'WP_CLI' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.DB.DirectDatabaseQuery

global $wpdb;
$wpdb->query( 'SET autocommit = 0' );
$wpdb->query( 'START TRANSACTION' );

$failures = 0;
$check    = function ( string $name, bool $passed ) use ( &$failures ) {
	WP_CLI::line( ( $passed ? 'ok    ' : 'FAIL  ' ) . $name );
	$failures += $passed ? 0 : 1;
};

// Capture emails instead of sending them.
$mails   = array();
$mail_ok = true;
add_filter(
	'pre_wp_mail',
	function ( $short_circuit, $mail ) use ( &$mails, &$mail_ok ) {
		$mails[] = $mail;
		return $mail_ok;
	},
	10,
	2
);

// Pin the facts, so results don't depend on this machine.
$fake = array();
add_filter(
	'site_pulse_snapshot',
	function ( $snapshot ) use ( &$fake ) {
		return array_merge( $snapshot, $fake );
	}
);
$healthy = array(
	'php_version'        => '8.4.0',
	'environment'        => 'production',
	'core_update'        => '',
	'plugin_updates'     => 0,
	'theme_updates'      => 0,
	'pending_updates'    => array(),
	'updates_checked_at' => time(),
	'debug_enabled'      => false,
	'debug_display'      => false,
	'https'              => true,
);

require_once ABSPATH . 'wp-admin/includes/template.php';
delete_option( 'site_pulse_settings' );
delete_option( 'site_pulse_alerted' );

$settings = new Site_Pulse_Settings();
$history  = new Site_Pulse_History();
$checks   = new Site_Pulse_Checks( $settings );
$monitor  = new Site_Pulse_Monitor( new Site_Pulse_Status(), $checks, $history, $settings );
$codes    = function () use ( $monitor ) {
	return wp_list_pluck( $monitor->get_report()['issues'], 'code' );
};
$save     = function ( array $values ) use ( $settings ) {
	update_option( 'site_pulse_settings', array_merge( $settings->all(), $values ) );
};

WP_CLI::line( '--- Snapshot' );
$real = ( new Site_Pulse_Status() )->get_snapshot();
$check( 'reads the real versions', PHP_VERSION === $real['php_version'] && get_bloginfo( 'version' ) === $real['wp_version'] );

$original_updates = get_site_transient( 'update_plugins' );
$plugin_file      = plugin_basename( SITE_PULSE_FILE );
set_site_transient(
	'update_plugins',
	(object) array(
		'last_checked' => 1234,
		'response'     => array( $plugin_file => (object) array( 'new_version' => '9.9.9' ) ),
	)
);
$real = ( new Site_Pulse_Status() )->get_snapshot();
$check( 'finds a pending plugin update', in_array( array( 'plugin', 'Site Pulse', SITE_PULSE_VERSION, '9.9.9' ), array_map( 'array_values', $real['pending_updates'] ), true ) );
$check( 'reports the oldest update check', 1234 >= $real['updates_checked_at'] );
set_site_transient( 'update_plugins', $original_updates );

$forgetful = '__return_null';
add_filter( 'site_pulse_snapshot', $forgetful, 99 );
$check( 'survives a filter that forgets to return', isset( $monitor->get_report()['snapshot']['wp_version'] ) );
remove_filter( 'site_pulse_snapshot', $forgetful, 99 );

WP_CLI::line( '--- Checks' );
$fake = $healthy;
$check( 'healthy site has no issues', array() === $codes() && 'ok' === $monitor->get_report()['status'] );
$cases = array(
	'core_update'       => array( 'core_update' => '99.0' ),
	'extension_updates' => array( 'theme_updates' => 1 ),
	'updates_stale'     => array( 'updates_checked_at' => 0 ),
	'php_version'       => array( 'php_version' => '8.2.30' ),
	'debug_enabled'     => array( 'debug_enabled' => true ),
	'debug_display'     => array(
		'debug_enabled' => true,
		'debug_display' => true,
	),
	'no_https'          => array( 'https' => false ),
);
foreach ( $cases as $code => $change ) {
	$fake = array_merge( $healthy, $change );
	$check( "reports only $code", array( $code ) === $codes() );
}
$check( 'no HTTPS is critical', 'critical' === $monitor->get_report()['status'] );
$fake = array_merge( $healthy, $cases['debug_display'], $cases['no_https'], array( 'environment' => 'local' ) );
$check( 'debug and HTTP are fine on a local site', array() === $codes() );
$save( array( 'update_threshold' => 3 ) );
$fake = array_merge( $healthy, array( 'plugin_updates' => 2 ) );
$check( 'stays quiet below the update threshold', array() === $codes() );

WP_CLI::line( '--- Settings' );
$dirty = $settings->sanitize(
	array(
		'alert_email'      => 'not-an-email',
		'frequency'        => 'every-second',
		'update_threshold' => '-0',
		'min_php'          => '<b>8</b>',
		'history_limit'    => '99999',
		'surprise'         => 'x',
	)
);
$check( 'rejects invalid values', '' === $dirty['alert_email'] && 'daily' === $dirty['frequency'] && '8.3' === $dirty['min_php'] );
$check( 'clamps numbers', 1 === $dirty['update_threshold'] && 365 === $dirty['history_limit'] );
$check( 'drops unknown keys', ! isset( $dirty['surprise'] ) );
$check( 'tells the user about rejected values', 2 === count( get_settings_errors( 'site_pulse_settings' ) ) );
$clean = $settings->sanitize(
	array(
		'alerts_enabled' => '1',
		'alert_email'    => 'ops@example.com',
		'frequency'      => 'hourly',
		'min_php'        => '8.2',
	)
);
$check( 'accepts valid values', true === $clean['alerts_enabled'] && 'ops@example.com' === $clean['alert_email'] && 'hourly' === $clean['frequency'] && '8.2' === $clean['min_php'] );

WP_CLI::line( '--- Schedule' );
$save( array( 'frequency' => 'hourly' ) );
$monitor->schedule();
$check( 'follows the frequency setting', 'hourly' === wp_get_schedule( 'site_pulse_check' ) );
$next = wp_next_scheduled( 'site_pulse_check' );
$monitor->schedule();
$check( 'does not reschedule needlessly', wp_next_scheduled( 'site_pulse_check' ) === $next );
Site_Pulse_Monitor::deactivate();
$check( 'deactivation clears it', false === wp_next_scheduled( 'site_pulse_check' ) );

WP_CLI::line( '--- Alerts' );
$fake = array_merge( $healthy, $cases['no_https'] );
$monitor->run();
$check( 'sends nothing while alerts are off', array() === $mails );
$save(
	array(
		'alerts_enabled' => true,
		'alert_email'    => 'ops@example.com',
	)
);
$mail_ok = false;
$monitor->run();
$mail_ok = true;
$monitor->run();
$check( 'retries after a failed email', 2 === count( $mails ) );
$check( 'goes to the configured address', 'ops@example.com' === $mails[1]['to'] );
$monitor->run();
$check( 'does not repeat a known issue', 2 === count( $mails ) );
$fake = array_merge( $fake, $cases['core_update'] );
$monitor->run();
$check( 'emails again for a new issue', 3 === count( $mails ) );
$fake = $healthy;
$monitor->run();
$monitor->run();
$check( 'says once when everything is fixed', 4 === count( $mails ) && false !== strpos( $mails[3]['subject'], 'resolved' ) );

WP_CLI::line( '--- History' );
$save( array( 'history_limit' => 2 ) );
$tricky = 'Back\\slash "quotes" & <b>tags</b>';
$fake   = array_merge( $healthy, array( 'note' => $tricky ) );
$monitor->run();
$past = $history->recent( 50 );
$check( 'prunes to the limit', 2 === count( $past ) );
$check( 'stores data unchanged, newest first', $tricky === $past[0]['snapshot']['note'] );

WP_CLI::line( '--- REST' );
$get = function ( string $route, array $params = array() ) {
	$request = new WP_REST_Request( 'GET', '/site-pulse/v1/' . $route );
	$request->set_query_params( $params );
	return rest_do_request( $request );
};
( new Site_Pulse_Access() )->install();
wp_set_current_user( 0 );
$check( 'visitors get 401', 401 === $get( 'status' )->get_status() && 401 === $get( 'history' )->get_status() );
foreach ( array(
	'editor'             => 403,
	'site_pulse_monitor' => 200,
	'administrator'      => 200,
) as $user_role => $expected ) {
	$user_id = wp_insert_user(
		array(
			'user_login' => 'pulse_test_' . $user_role,
			'user_pass'  => wp_generate_password(),
			'role'       => $user_role,
		)
	);
	wp_set_current_user( $user_id );
	$check( "$user_role gets $expected", $expected === $get( 'status' )->get_status() );
}
$check( 'exposes fields added by filters', $tricky === $get( 'status' )->get_data()['snapshot']['note'] );
$check( 'history honours per_page', 1 === count( $get( 'history', array( 'per_page' => '1' ) )->get_data() ) );
$check( 'history rejects a bad per_page', 400 === $get( 'history', array( 'per_page' => '0' ) )->get_status() );

WP_CLI::line( '--- Output escaping' );
require_once ABSPATH . 'wp-admin/includes/dashboard.php';
$fake = array_merge( $healthy, array( 'php_version' => '<script>1</script>' ) );
ob_start();
( new Site_Pulse_Dashboard( $monitor ) )->render();
$html = ob_get_clean();
$check( 'widget escapes values', false === strpos( $html, '<script>' ) && false !== strpos( $html, '&lt;script&gt;' ) );

WP_CLI::line( '--- Uninstall' );
$monitor->schedule();
define( 'WP_UNINSTALL_PLUGIN', $plugin_file );
require SITE_PULSE_DIR . 'uninstall.php';
$left = (int) $wpdb->get_var( "SELECT (SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE 'site\_pulse%') + (SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'site_pulse_log') + (SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = '_site_pulse_report')" );
$check( 'leaves nothing behind', 0 === $left && null === get_role( 'site_pulse_monitor' ) && false === wp_next_scheduled( 'site_pulse_check' ) );

$wpdb->query( 'ROLLBACK' );
wp_cache_flush();

if ( $failures ) {
	WP_CLI::error( "$failures test(s) failed." );
}
WP_CLI::success( 'All tests passed.' );
