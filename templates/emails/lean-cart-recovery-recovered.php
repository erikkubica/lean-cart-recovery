<?php
/**
 * Store notification: abandoned cart recovered (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/lean-cart-recovery-recovered.php.
 *
 * @package LeanCartRecovery
 * @version 1.0.0
 *
 * @var \WC_Order $order              Order.
 * @var object    $row                Cart row.
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Additional content.
 * @var bool      $sent_to_admin      True.
 * @var bool      $plain_text         False.
 * @var \WC_Email $email              Email object.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
/* translators: 1: shopper email, 2: number of reminders sent */
printf( esc_html__( '%1$s placed an order after %2$d cart reminder(s).', 'lean-cart-recovery' ), esc_html( $row->email ), (int) $row->steps_sent );
?>
</p>
<?php
if ( $order ) {
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
}
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
