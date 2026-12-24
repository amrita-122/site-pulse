<?php
/**
 * Removes everything the plugin stored. WordPress runs this when the plugin is deleted.
 * The plugin itself isn't loaded here, so names are written out in full.
 *
 * @package Site_Pulse
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$site_pulse_clean_site = function () {
	$log_ids = get_posts(
		array(
			'post_type'   => 'site_pulse_log',
			'post_status' => 'private',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	foreach ( $log_ids as $log_id ) {
		wp_delete_post( $log_id, true );
	}

	delete_option( 'site_pulse_settings' );
	delete_option( 'site_pulse_alerted' );
	delete_option( 'site_pulse_version' );
	remove_role( 'site_pulse_monitor' );
	wp_clear_scheduled_hook( 'site_pulse_check' );
};

if ( is_multisite() ) {
	$site_pulse_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_pulse_site_ids as $site_pulse_site_id ) {
		switch_to_blog( $site_pulse_site_id );
		$site_pulse_clean_site();
		restore_current_blog();
	}
} else {
	$site_pulse_clean_site();
}
