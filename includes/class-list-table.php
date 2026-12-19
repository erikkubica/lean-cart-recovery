<?php
/**
 * Abandoned carts list table.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Abandoned carts list.
 */
class List_Table extends \WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cart',
				'plural'   => 'carts',
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'email'      => __( 'Email', 'lean-cart-recovery' ),
			'total'      => __( 'Cart total', 'lean-cart-recovery' ),
			'items'      => __( 'Items', 'lean-cart-recovery' ),
			'status'     => __( 'Status', 'lean-cart-recovery' ),
			'steps_sent' => __( 'Reminders', 'lean-cart-recovery' ),
			'updated'    => __( 'Last activity', 'lean-cart-recovery' ),
			'order'      => __( 'Order', 'lean-cart-recovery' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'email'   => array( 'email', false ),
			'total'   => array( 'total', false ),
			'updated' => array( 'updated', true ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'lean-cart-recovery' ) );
	}

	/**
	 * Status views with counts.
	 *
	 * @return array
	 */
	protected function get_views() {
		global $wpdb;
		$counts  = wp_list_pluck( $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', Plugin::table() ) ), 'n', 'status' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$current = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base    = admin_url( 'admin.php?page=lean-cart-recovery' );
		$views   = array( 'all' => sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $base ), '' === $current ? ' class="current"' : '', esc_html__( 'All', 'lean-cart-recovery' ), array_sum( $counts ) ) );
		foreach ( Admin::statuses() as $status => $label ) {
			if ( ! empty( $counts[ $status ] ) ) {
				$views[ $status ] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'status', $status, $base ) ), $current === $status ? ' class="current"' : '', esc_html( $label ), $counts[ $status ] );
			}
		}
		return $views;
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$per_page = 20;
		$where    = '1=1';
		$args     = array( Plugin::table() );
		if ( ! empty( $_GET['status'] ) ) {
			$where .= ' AND status = %s';
			$args[] = sanitize_key( $_GET['status'] );
		}
		if ( ! empty( $_GET['s'] ) ) {
			$where .= ' AND email LIKE %s';
			$args[] = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) . '%';
		}
		$orderby = isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], array( 'email', 'total', 'updated' ), true ) ? sanitize_key( $_GET['orderby'] ) : 'updated';
		$order   = isset( $_GET['order'] ) && 'asc' === $_GET['order'] ? 'ASC' : 'DESC';
		// phpcs:enable
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where holds placeholders only, $order is whitelisted.
		$total       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $args ) );
		$args[]      = $orderby;
		$args[]      = $per_page;
		$args[]      = ( $this->get_pagenum() - 1 ) * $per_page;
		$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT id, email, total, currency, cart, status, steps_sent, updated, order_id, order_total FROM %i WHERE {$where} ORDER BY %i {$order} LIMIT %d OFFSET %d", $args ) );
		// phpcs:enable
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'email' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="id[]" value="' . (int) $item->id . '" />';
	}

	/**
	 * Email with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_email( $item ) {
		$view   = add_query_arg(
			array(
				'action' => 'view',
				'id'     => $item->id,
			),
			admin_url( 'admin.php?page=lean-cart-recovery' )
		);
		$delete = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'delete',
					'id'     => $item->id,
				),
				admin_url( 'admin.php?page=lean-cart-recovery' )
			),
			'lean_cart_recovery_delete'
		);
		return '<strong><a href="' . esc_url( $view ) . '">' . esc_html( $item->email ) . '</a></strong>' . $this->row_actions(
			array(
				'view'   => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'lean-cart-recovery' ) . '</a>',
				'delete' => '<a class="submitdelete" href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'lean-cart-recovery' ) . '</a>',
			)
		);
	}

	/**
	 * Other columns.
	 *
	 * @param object $item   Row.
	 * @param string $column Column.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		$statuses = Admin::statuses();
		switch ( $column ) {
			case 'total':
				return Plugin::price( $item->total, $item->currency );
			case 'items':
				return (string) array_sum( wp_list_pluck( (array) json_decode( $item->cart, true ), 'quantity' ) );
			case 'status':
				return '<mark class="order-status status-' . esc_attr( 'recovered' === $item->status ? 'completed' : ( 'abandoned' === $item->status ? 'on-hold' : 'pending' ) ) . '"><span>' . esc_html( isset( $statuses[ $item->status ] ) ? $statuses[ $item->status ] : $item->status ) . '</span></mark>';
			case 'steps_sent':
				return (string) (int) $item->steps_sent;
			case 'updated':
				$time = strtotime( $item->updated . ' UTC' );
				/* translators: %s: human time difference */
				return '<time title="' . esc_attr( wp_date( 'c', $time ) ) . '">' . esc_html( sprintf( __( '%s ago', 'lean-cart-recovery' ), human_time_diff( $time ) ) ) . '</time>';
			case 'order':
				return Admin::order_link( $item );
		}
		return '';
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No carts captured yet.', 'lean-cart-recovery' );
	}
}
