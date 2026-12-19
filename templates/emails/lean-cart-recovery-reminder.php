<?php
/**
 * Abandoned cart reminder (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/lean-cart-recovery-reminder.php.
 *
 * @package LeanCartRecovery
 * @version 1.0.0
 *
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Additional content.
 * @var string    $first_name         Shopper first name.
 * @var array     $items              Items: product, name, quantity, image, url, total (HTML).
 * @var string    $total              Cart total (HTML).
 * @var string    $recovery_url       Restore-cart link.
 * @var string    $unsubscribe_url    Unsubscribe link.
 * @var string    $coupon             Coupon code ('' if none).
 * @var string    $discount           Discount, e.g. "10%".
 * @var \WC_Email $email              Email object.
 */

defined( 'ABSPATH' ) || exit;

$lcr_button = get_option( 'woocommerce_email_base_color', '#7f54b3' );
$lcr_button = $lcr_button ? $lcr_button : '#7f54b3';

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
if ( $first_name ) {
	/* translators: %s: first name */
	printf( esc_html__( 'Hi %s,', 'lean-cart-recovery' ), esc_html( $first_name ) );
} else {
	esc_html_e( 'Hi,', 'lean-cart-recovery' );
}
?>
</p>
<p><?php esc_html_e( 'You left these items in your cart. We saved them for you, so you can finish your order in a click.', 'lean-cart-recovery' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" border="1" width="100%" style="width:100%;border-collapse:collapse;margin-bottom:16px;">
	<tbody>
	<?php foreach ( $items as $lcr_item ) : ?>
		<tr>
			<td class="td" style="width:64px;vertical-align:middle;">
				<img src="<?php echo esc_url( $lcr_item['image'] ); ?>" alt="" width="64" height="64" style="display:block;width:64px;height:64px;object-fit:cover;" />
			</td>
			<td class="td" style="vertical-align:middle;">
				<?php if ( $lcr_item['url'] ) : ?>
					<a href="<?php echo esc_url( $lcr_item['url'] ); ?>"><?php echo esc_html( $lcr_item['name'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $lcr_item['name'] ); ?>
				<?php endif; ?>
				&times; <?php echo esc_html( wc_stock_amount( $lcr_item['quantity'] ) ); ?>
			</td>
			<td class="td" style="vertical-align:middle;text-align:right;white-space:nowrap;"><?php echo wp_kses_post( $lcr_item['total'] ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
	<tfoot>
		<tr>
			<th class="td" scope="row" colspan="2" style="text-align:left;"><?php esc_html_e( 'Total', 'lean-cart-recovery' ); ?></th>
			<td class="td" style="text-align:right;white-space:nowrap;"><?php echo wp_kses_post( $total ); ?></td>
		</tr>
	</tfoot>
</table>

<?php if ( $coupon ) : ?>
	<p>
		<?php
		/* translators: 1: discount, e.g. 10%, 2: coupon code */
		printf( esc_html__( 'Finish your order now and get %1$s off with the code %2$s. It is applied automatically when you use the button below.', 'lean-cart-recovery' ), esc_html( $discount ), '<strong>' . esc_html( $coupon ) . '</strong>' );
		?>
	</p>
<?php endif; ?>

<p style="margin:24px 0;text-align:center;">
	<a href="<?php echo esc_url( $recovery_url ); ?>" style="display:inline-block;padding:16px 32px;background-color:<?php echo esc_attr( $lcr_button ); ?>;color:<?php echo esc_attr( wc_hex_is_light( $lcr_button ) ? '#000000' : '#ffffff' ); ?>;border-radius:4px;font-weight:bold;font-size:15px;text-decoration:none;"><?php esc_html_e( 'Complete your order', 'lean-cart-recovery' ); ?></a>
</p>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
?>
<p style="font-size:12px;opacity:.7;">
	<?php
	/* translators: %s: unsubscribe link */
	printf( esc_html__( 'Do not want these reminders? %s', 'lean-cart-recovery' ), '<a href="' . esc_url( $unsubscribe_url ) . '">' . esc_html__( 'Unsubscribe', 'lean-cart-recovery' ) . '</a>' );
	?>
</p>
<?php
do_action( 'woocommerce_email_footer', $email );
