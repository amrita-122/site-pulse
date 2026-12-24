<?php
/**
 * Log of past checks, stored as a private custom post type.
 *
 * @package Site_Pulse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Saves, reads and prunes past reports.
 */
class Site_Pulse_History {

	const POST_TYPE = 'site_pulse_log';
	const META_KEY  = '_site_pulse_report';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Register the post type. It is for storage only, so it has no public pages or admin screens.
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'            => __( 'Site Pulse log', 'site-pulse' ),
				'public'           => false,
				'can_export'       => false,
				'delete_with_user' => false,
				'supports'         => array( 'title' ),
			)
		);
	}

	/**
	 * Save a report and delete the oldest ones over the limit.
	 *
	 * @param array $report Output of Site_Pulse_Monitor::get_report().
	 * @param int   $limit  How many reports to keep.
	 */
	public function record( array $report, int $limit ): void {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'post_title'  => $report['generated_at'],
			)
		);

		if ( $id ) {
			// WordPress strips slashes from metadata when saving, so add them first.
			update_post_meta( $id, self::META_KEY, wp_slash( $report ) );
		}

		// Keep the newest $limit. One check adds one entry, so there is usually one to remove.
		// After the limit is lowered a lot, the rest go over the next few checks.
		$old = $this->query(
			array(
				'posts_per_page' => 100,
				'offset'         => $limit,
				'fields'         => 'ids',
			)
		);
		foreach ( $old as $old_id ) {
			wp_delete_post( $old_id, true );
		}
	}

	/**
	 * Get past reports, newest first.
	 *
	 * @param int $count How many to return.
	 */
	public function recent( int $count ): array {
		$reports = array();
		foreach ( $this->query( array( 'posts_per_page' => $count ) ) as $post ) {
			$report = get_post_meta( $post->ID, self::META_KEY, true );
			if ( is_array( $report ) ) {
				$reports[] = $report;
			}
		}
		return $reports;
	}

	/**
	 * Query log entries, newest first.
	 *
	 * @param array $args Extra WP_Query arguments.
	 */
	private function query( array $args ): array {
		$query = new WP_Query(
			$args + array(
				'post_type'     => self::POST_TYPE,
				'post_status'   => 'private',
				'orderby'       => 'ID',
				'order'         => 'DESC',
				'no_found_rows' => true, // Skip counting the total: nothing here needs page numbers.
			)
		);
		return $query->posts;
	}
}
