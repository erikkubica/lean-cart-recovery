<?php
/**
 * WP-CLI commands.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Manage abandoned carts.
 */
class CLI {

	/**
	 * List captured carts.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : open, abandoned, recovered, converted, unsubscribed or expired.
	 *
	 * [--format=<format>]
	 * : table, csv, json, yaml, ids or count. Default table.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function list( $args, $assoc ) {
		global $wpdb;
		$sql = 'SELECT id, email, status, steps_sent, total, currency, lang, order_id, updated, abandoned_at FROM %i';
		$arg = array( Plugin::table() );
		if ( ! empty( $assoc['status'] ) ) {
			$sql  .= ' WHERE status = %s';
			$arg[] = $assoc['status'];
		}
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY id DESC', $arg ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$format = isset( $assoc['format'] ) ? $assoc['format'] : 'table';
		if ( 'ids' === $format ) {
			\WP_CLI::line( implode( ' ', wp_list_pluck( $rows, 'id' ) ) );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'email', 'status', 'steps_sent', 'total', 'currency', 'lang', 'order_id', 'updated', 'abandoned_at' ) );
	}

	/**
	 * Mark idle carts abandoned and send due reminders now.
	 */
	public function run() {
		Plugin::schedule();
		Plugin::tick();
		$ids = as_get_scheduled_actions(
			array(
				'hook'     => 'lean_cart_recovery_send',
				'group'    => Plugin::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => -1,
			),
			'ids'
		);
		foreach ( $ids as $id ) {
			\ActionScheduler::runner()->process_action( $id, 'WP CLI' );
		}
		/* translators: %d: number of jobs */
		\WP_CLI::success( sprintf( 'Processed %d reminder job(s).', count( $ids ) ) );
	}

	/**
	 * Delete carts not updated for a number of days.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Default: the retention setting.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function purge( $args, $assoc ) {
		$count = Plugin::purge( isset( $assoc['days'] ) ? (int) $assoc['days'] : null );
		\WP_CLI::success( sprintf( 'Deleted %d cart(s).', $count ) );
	}
}
