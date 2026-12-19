<?php
/**
 * WooCommerce > Abandoned carts.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
class Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_filter( 'plugin_action_links_' . plugin_basename( LEAN_CART_RECOVERY_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter(
			'woocommerce_screen_ids',
			function ( $ids ) {
				$ids[] = 'woocommerce_page_lean-cart-recovery';
				return $ids;
			}
		);
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'open'         => __( 'Open', 'lean-cart-recovery' ),
			'abandoned'    => __( 'Abandoned', 'lean-cart-recovery' ),
			'recovered'    => __( 'Recovered', 'lean-cart-recovery' ),
			'converted'    => __( 'Ordered', 'lean-cart-recovery' ),
			'unsubscribed' => __( 'Unsubscribed', 'lean-cart-recovery' ),
			'expired'      => __( 'Expired', 'lean-cart-recovery' ),
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=lean_cart_recovery' ) ) . '">' . esc_html__( 'Settings', 'lean-cart-recovery' ) . '</a>' );
		return $links;
	}

	/**
	 * Submenu under WooCommerce.
	 */
	public static function menu() {
		$hook = add_submenu_page( 'woocommerce', __( 'Abandoned carts', 'lean-cart-recovery' ), __( 'Abandoned carts', 'lean-cart-recovery' ), 'manage_woocommerce', 'lean-cart-recovery', array( __CLASS__, 'page' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
		add_action( 'load-' . $hook, array( __CLASS__, 'actions' ) );
	}

	/**
	 * Handle deletes before output.
	 */
	public static function actions() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}
		$ids = array();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
		$action = '-1' === $action || '' === $action ? ( isset( $_REQUEST['action2'] ) ? sanitize_key( $_REQUEST['action2'] ) : '' ) : $action;
		if ( 'delete' === $action && isset( $_REQUEST['id'] ) ) {
			if ( is_array( $_REQUEST['id'] ) ) {
				check_admin_referer( 'bulk-carts' );
				$ids = array_map( 'absint', $_REQUEST['id'] );
			} else {
				check_admin_referer( 'lean_cart_recovery_delete' );
				$ids = array( absint( $_REQUEST['id'] ) );
			}
		}
		// phpcs:enable
		if ( $ids ) {
			$count = Plugin::delete( $ids );
			wp_safe_redirect( add_query_arg( 'deleted', $count, admin_url( 'admin.php?page=lean-cart-recovery' ) ) );
			exit;
		}
	}

	/**
	 * Render the list or a single cart.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only views.
		if ( isset( $_GET['action'], $_GET['id'] ) && 'view' === $_GET['action'] ) {
			self::view( absint( $_GET['id'] ) );
			return;
		}
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		require_once LEAN_CART_RECOVERY_DIR . 'includes/class-list-table.php';
		$table = new List_Table();
		$table->prepare_items();
		$stats = Plugin::stats( 30 );
		$money = array();
		foreach ( $stats['revenue'] as $line ) {
			$money[] = Plugin::price( $line->total, $line->currency );
		}
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Abandoned carts', 'lean-cart-recovery' ) . '</h1>';
		echo ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=lean_cart_recovery' ) ) . '">' . esc_html__( 'Settings', 'lean-cart-recovery' ) . '</a><hr class="wp-header-end">';
		if ( isset( $_GET['deleted'] ) ) {
			/* translators: %d: number of carts */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d cart deleted.', '%d carts deleted.', absint( $_GET['deleted'] ), 'lean-cart-recovery' ), absint( $_GET['deleted'] ) ) ) . '</p></div>';
		}
		echo '<p>' . wp_kses_post(
			sprintf(
				/* translators: 1: abandoned count, 2: recovered count, 3: revenue */
				__( 'Last 30 days: <strong>%1$d</strong> abandoned, <strong>%2$d</strong> recovered, <strong>%3$s</strong> recovered revenue.', 'lean-cart-recovery' ),
				(int) $stats['abandoned'],
				(int) $stats['recovered'],
				$money ? implode( ' + ', $money ) : wc_price( 0 )
			)
		) . '</p>';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="lean-cart-recovery">';
		if ( ! empty( $_GET['status'] ) ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( $_GET['status'] ) ) . '">';
		}
		$table->search_box( __( 'Search email', 'lean-cart-recovery' ), 'lean-cart-recovery' );
		$table->display();
		echo '</form></div>';
		// phpcs:enable
	}

	/**
	 * Single cart: items and timeline.
	 *
	 * @param int $id Row id.
	 */
	private static function view( $id ) {
		$row = Plugin::get( $id );
		echo '<div class="wrap"><h1>';
		/* translators: %d: cart id */
		echo esc_html( sprintf( __( 'Abandoned cart #%d', 'lean-cart-recovery' ), $id ) );
		echo '</h1><p><a href="' . esc_url( admin_url( 'admin.php?page=lean-cart-recovery' ) ) . '">&larr; ' . esc_html__( 'All carts', 'lean-cart-recovery' ) . '</a></p>';
		if ( ! $row ) {
			echo '<p>' . esc_html__( 'Cart not found.', 'lean-cart-recovery' ) . '</p></div>';
			return;
		}
		$statuses = self::statuses();
		$fields   = array(
			__( 'Email', 'lean-cart-recovery' )     => esc_html( $row->email ),
			__( 'Name', 'lean-cart-recovery' )      => esc_html( $row->first_name ),
			__( 'Phone', 'lean-cart-recovery' )     => esc_html( $row->phone ),
			__( 'Status', 'lean-cart-recovery' )    => esc_html( isset( $statuses[ $row->status ] ) ? $statuses[ $row->status ] : $row->status ),
			__( 'Total', 'lean-cart-recovery' )     => Plugin::price( $row->total, $row->currency ),
			__( 'Language', 'lean-cart-recovery' )  => esc_html( trim( $row->lang . ' ' . $row->locale ) ),
			__( 'Reminders', 'lean-cart-recovery' ) => (int) $row->steps_sent,
			__( 'Order', 'lean-cart-recovery' )     => self::order_link( $row ),
		);
		echo '<table class="widefat striped" style="max-width:800px"><tbody>';
		foreach ( $fields as $label => $value ) {
			echo '<tr><th style="width:160px">' . esc_html( $label ) . '</th><td>' . wp_kses_post( $value ) . '</td></tr>';
		}
		echo '</tbody></table><h2>' . esc_html__( 'Items', 'lean-cart-recovery' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:800px"><thead><tr><th>' . esc_html__( 'Product', 'lean-cart-recovery' ) . '</th><th>' . esc_html__( 'Quantity', 'lean-cart-recovery' ) . '</th><th>' . esc_html__( 'Total', 'lean-cart-recovery' ) . '</th></tr></thead><tbody>';
		foreach ( Plugin::email_items( $row ) as $item ) {
			$name = $item['product'] ? '<a href="' . esc_url( get_edit_post_link( $item['product']->get_parent_id() ? $item['product']->get_parent_id() : $item['product']->get_id() ) ) . '">' . esc_html( $item['name'] ) . '</a>' : esc_html( $item['name'] );
			echo '<tr><td>' . wp_kses_post( $name ) . '</td><td>' . esc_html( wc_stock_amount( $item['quantity'] ) ) . '</td><td>' . wp_kses_post( $item['total'] ) . '</td></tr>';
		}
		echo '</tbody></table><h2>' . esc_html__( 'Timeline', 'lean-cart-recovery' ) . '</h2><ul>';
		$labels = array(
			'captured'     => __( 'Cart captured', 'lean-cart-recovery' ),
			'returned'     => __( 'Shopper came back', 'lean-cart-recovery' ),
			/* translators: %s: reminder number */
			'email_sent'   => __( 'Reminder %s sent', 'lean-cart-recovery' ),
			/* translators: %s: reminder number */
			'email_failed' => __( 'Reminder %s failed to send', 'lean-cart-recovery' ),
			/* translators: %s: reminder number */
			'skipped'      => __( 'Reminder %s skipped (email disabled)', 'lean-cart-recovery' ),
			'clicked'      => __( 'Recovery link opened', 'lean-cart-recovery' ),
			/* translators: %s: order id */
			'recovered'    => __( 'Recovered by order #%s', 'lean-cart-recovery' ),
			/* translators: %s: order id */
			'converted'    => __( 'Ordered before any reminder (order #%s)', 'lean-cart-recovery' ),
			'unsubscribed' => __( 'Unsubscribed', 'lean-cart-recovery' ),
			'expired'      => __( 'Expired', 'lean-cart-recovery' ),
			'emptied'      => __( 'Cart emptied', 'lean-cart-recovery' ),
		);
		$events = isset( $row->meta['events'] ) ? (array) $row->meta['events'] : array();
		if ( $row->abandoned_at ) {
			$events[]            = array( strtotime( $row->abandoned_at . ' UTC' ), 'abandoned', '' );
			$labels['abandoned'] = __( 'Abandoned', 'lean-cart-recovery' );
			usort(
				$events,
				function ( $a, $b ) {
					return $a[0] - $b[0];
				}
			);
		}
		foreach ( $events as $event ) {
			$label = isset( $labels[ $event[1] ] ) ? sprintf( $labels[ $event[1] ], $event[2] ) : $event[1];
			echo '<li><code>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $event[0] ) ) . '</code> ' . esc_html( $label ) . '</li>';
		}
		echo '</ul>';
		if ( ! empty( $row->meta['coupons'] ) ) {
			echo '<p>' . esc_html__( 'Coupons:', 'lean-cart-recovery' ) . ' <code>' . esc_html( implode( ', ', $row->meta['coupons'] ) ) . '</code></p>';
		}
		echo '</div>';
	}

	/**
	 * Link to the order of a row.
	 *
	 * @param object $row Row.
	 * @return string HTML.
	 */
	public static function order_link( $row ) {
		$order = $row->order_id ? wc_get_order( $row->order_id ) : null;
		if ( ! $order ) {
			return $row->order_id ? '#' . (int) $row->order_id : '&ndash;';
		}
		return '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' . ( 'recovered' === $row->status ? ' (' . Plugin::price( $row->order_total, $order->get_currency() ) . ')' : '' );
	}
}
