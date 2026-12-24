<?php
/**
 * Data layer: collects facts about the site.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Only gathers data. Judging it is Site_Pulse_Checks' job; showing it is up to
 * the dashboard, REST and CLI classes.
 */
class Site_Pulse_Status {

	/**
	 * Collect the current state of the site.
	 */
	public function get_snapshot(): array {
		// These admin functions aren't loaded on every request, so load them on demand.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';

		$plugins = $this->plugin_updates();
		$themes  = $this->theme_updates();

		$snapshot = array(
			'wp_version'         => get_bloginfo( 'version' ),
			'php_version'        => PHP_VERSION,
			'environment'        => wp_get_environment_type(),
			'core_update'        => $this->core_update(),
			'plugin_updates'     => count( $plugins ),
			'theme_updates'      => count( $themes ),
			'pending_updates'    => array_merge( $plugins, $themes ),
			'updates_checked_at' => $this->updates_checked_at(),
			'active_plugins'     => $this->active_plugin_count(),
			'debug_enabled'      => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'debug_display'      => defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
			// Not is_ssl(): that describes the current request, and is always false in cron and WP-CLI.
			'https'              => wp_is_using_https(),
		);

		/**
		 * Filters the snapshot, so other code can add or change fields.
		 *
		 * @param array $snapshot Field name => value.
		 */
		$filtered = apply_filters( 'site_pulse_snapshot', $snapshot );

		// Keep the built-in fields even if a callback drops one or forgets to return.
		return is_array( $filtered ) ? array_merge( $snapshot, $filtered ) : $snapshot;
	}

	/**
	 * Ask WordPress.org for fresh update data. Makes HTTP requests, so it can be slow.
	 */
	public function refresh_updates(): void {
		// WordPress skips checks it made recently. Ageing the timestamps makes it look
		// again, while keeping the known results in case the request fails.
		foreach ( array( 'update_plugins', 'update_themes' ) as $name ) {
			$data = get_site_transient( $name );
			if ( is_object( $data ) ) {
				$data->last_checked = 0;
				set_site_transient( $name, $data );
			}
		}

		wp_version_check( array(), true );
		wp_update_plugins();
		wp_update_themes();
	}

	/**
	 * The WordPress version available to upgrade to, or an empty string.
	 */
	private function core_update(): string {
		// Include updates someone dismissed: hidden is not the same as installed.
		$updates = get_core_updates( array( 'dismissed' => true ) );

		foreach ( is_array( $updates ) ? $updates : array() as $update ) {
			if ( isset( $update->response, $update->current ) && 'upgrade' === $update->response ) {
				return (string) $update->current;
			}
		}
		return '';
	}

	/**
	 * Plugins with an update waiting.
	 */
	private function plugin_updates(): array {
		$list = array();
		foreach ( get_plugin_updates() as $plugin ) {
			$list[] = array(
				'type' => 'plugin',
				'name' => wp_strip_all_tags( $plugin->Name ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				'from' => (string) $plugin->Version, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				'to'   => (string) ( $plugin->update->new_version ?? '' ),
			);
		}
		return $list;
	}

	/**
	 * Themes with an update waiting.
	 */
	private function theme_updates(): array {
		$list = array();
		foreach ( get_theme_updates() as $theme ) {
			$list[] = array(
				'type' => 'theme',
				'name' => wp_strip_all_tags( $theme->get( 'Name' ) ),
				'from' => (string) $theme->get( 'Version' ),
				'to'   => (string) ( $theme->update['new_version'] ?? '' ),
			);
		}
		return $list;
	}

	/**
	 * When WordPress last looked for updates (the oldest of core, plugins and themes).
	 * Zero means at least one was never checked, so "0 updates" can't be trusted.
	 */
	private function updates_checked_at(): int {
		$times = array();
		foreach ( array( 'update_core', 'update_plugins', 'update_themes' ) as $name ) {
			$data    = get_site_transient( $name );
			$times[] = (int) ( $data->last_checked ?? 0 );
		}
		return min( $times );
	}

	/**
	 * Count active plugins, including network-activated ones on multisite.
	 */
	private function active_plugin_count(): int {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return count( array_unique( $active ) );
	}
}
