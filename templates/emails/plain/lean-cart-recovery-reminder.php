<?php
/**
 * Abandoned cart reminder (plain text).
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/lean-cart-recovery-reminder.php.
 *
 * @package LeanCartRecovery
 * @version 1.0.0
 *
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Additional content.
 * @var string    $first_name         Shopper first name.
 * @var array     $items              Items.
 * @var string    $total              Cart total (HTML).
 * @var string    $recovery_url       Restore-cart link.
 * @var string    $unsubscribe_url    Unsubscribe link.
 * @var string    $coupon             Coupon code.
 * @var string    $discount           Discount.
 * @var \WC_Email $email              Email object.
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
/* translators: %s: first name */
echo esc_html( $first_name ? sprintf( __( 'Hi %s,', 'lean-cart-recovery' ), $first_name ) : __( 'Hi,', 'lean-cart-recovery' ) ) . "\n\n";
echo esc_html__( 'You left these items in your cart. We saved them for you, so you can finish your order in a click.', 'lean-cart-recovery' ) . "\n\n";
foreach ( $items as $lcr_item ) {
	echo esc_html( $lcr_item['name'] . ' x ' . wc_stock_amount( $lcr_item['quantity'] ) . ': ' . wp_strip_all_tags( html_entity_decode( $lcr_item['total'], ENT_QUOTES, 'UTF-8' ) ) ) . "\n";
}
echo "\n" . esc_html__( 'Total', 'lean-cart-recovery' ) . ': ' . esc_html( wp_strip_all_tags( html_entity_decode( $total, ENT_QUOTES, 'UTF-8' ) ) ) . "\n\n";
if ( $coupon ) {
	/* translators: 1: discount, 2: coupon code */
	echo esc_html( sprintf( __( 'Finish your order now and get %1$s off with the code %2$s. It is applied automatically when you use the link below.', 'lean-cart-recovery' ), $discount, $coupon ) ) . "\n\n";
}
echo esc_html__( 'Complete your order', 'lean-cart-recovery' ) . ': ' . esc_url_raw( $recovery_url ) . "\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo esc_html__( 'Unsubscribe', 'lean-cart-recovery' ) . ': ' . esc_url_raw( $unsubscribe_url ) . "\n\n";
echo "----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
