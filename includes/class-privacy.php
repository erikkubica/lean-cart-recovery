<?php
/**
 * Personal data exporter, eraser and privacy policy text.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy tools.
 */
class Privacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['lean-cart-recovery'] = array(
			'exporter_friendly_name' => __( 'Abandoned carts', 'lean-cart-recovery' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['lean-cart-recovery'] = array(
			'eraser_friendly_name' => __( 'Abandoned carts', 'lean-cart-recovery' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Rows of an email.
	 *
	 * @param string $email Email.
	 * @return object[]
	 */
	private static function rows( $email ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Plugin::table(), $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Export.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$data = array();
		foreach ( self::rows( $email ) as $row ) {
			$names  = wp_list_pluck( (array) json_decode( $row->cart, true ), 'name' );
			$data[] = array(
				'group_id'    => 'lean-cart-recovery',
				'group_label' => __( 'Abandoned carts', 'lean-cart-recovery' ),
				'item_id'     => 'lean-cart-recovery-' . $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Email', 'lean-cart-recovery' ),
						'value' => $row->email,
					),
					array(
						'name'  => __( 'Name', 'lean-cart-recovery' ),
						'value' => $row->first_name,
					),
					array(
						'name'  => __( 'Phone', 'lean-cart-recovery' ),
						'value' => $row->phone,
					),
					array(
						'name'  => __( 'Items', 'lean-cart-recovery' ),
						'value' => implode( ', ', array_filter( $names ) ),
					),
					array(
						'name'  => __( 'Total', 'lean-cart-recovery' ),
						'value' => $row->total . ' ' . $row->currency,
					),
					array(
						'name'  => __( 'Status', 'lean-cart-recovery' ),
						'value' => $row->status,
					),
					array(
						'name'  => __( 'Created', 'lean-cart-recovery' ),
						'value' => $row->created,
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$count = Plugin::delete( wp_list_pluck( self::rows( $email ), 'id' ) );
		return array(
			'items_removed'  => $count > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Lean Cart Recovery', 'lean-cart-recovery' ),
				wp_kses_post( wpautop( __( 'When you enter your email address on the checkout page, we save it together with the contents of your cart (and your name and phone number, if entered) so we can remind you by email if you do not finish your order. Every reminder contains a link to stop further reminders. This data is deleted once it is no longer needed, at the latest after the retention period set by the store.', 'lean-cart-recovery' ) ) )
			);
		}
	}
}
