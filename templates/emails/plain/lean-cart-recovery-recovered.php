<?php
/**
 * Store notification: abandoned cart recovered (plain text).
 *
 * @package LeanCartRecovery
 * @version 1.0.0
 *
 * @var \WC_Order $order              Order.
 * @var object    $row                Cart row.
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Additional content.
 * @var bool      $sent_to_admin      True.
 * @var bool      $plain_text         True.
 * @var \WC_Email $email              Email object.
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
/* translators: 1: shopper email, 2: number of reminders sent */
echo esc_html( sprintf( __( '%1$s placed an order after %2$d cart reminder(s).', 'lean-cart-recovery' ), $row->email, (int) $row->steps_sent ) ) . "\n\n";
if ( $order ) {
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
}
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
