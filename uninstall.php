<?php
/**
 * Uninstall: drop the table, options, scheduled jobs and email settings.
 *
 * @package LeanCartRecovery
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'lean_cart_recovery_tick', 'lean_cart_recovery_purge', 'lean_cart_recovery_send' ) as $lean_cart_recovery_hook ) {
		as_unschedule_all_actions( $lean_cart_recovery_hook, null, 'lean-cart-recovery' );
	}
}

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'lean_cart_recovery' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange

// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", 'lean\_cart\_recovery\_%', 'woocommerce\_lean\_cart\_recovery\_%' ) );
delete_transient( 'lean_cart_recovery_scheduled' );
