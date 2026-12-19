<?php
/**
 * Store notification when an abandoned cart is recovered.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Store notification when a cart is recovered (off by default).
 */
class Email_Recovered extends \WC_Email {

	/**
	 * Cart row.
	 *
	 * @var object|null
	 */
	public $row;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'lean_cart_recovery_recovered';
		$this->title          = __( 'Recovered cart', 'lean-cart-recovery' );
		$this->description    = __( 'Sent to the store when a shopper orders after a cart reminder.', 'lean-cart-recovery' );
		$this->template_html  = 'emails/lean-cart-recovery-recovered.php';
		$this->template_plain = 'emails/plain/lean-cart-recovery-recovered.php';
		$this->template_base  = LEAN_CART_RECOVERY_DIR . 'templates/';
		$this->placeholders   = array(
			'{order_number}' => '',
			'{order_date}'   => '',
		);
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}]: Abandoned cart recovered, order #{order_number}', 'lean-cart-recovery' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Abandoned cart recovered', 'lean-cart-recovery' );
	}

	/**
	 * Send.
	 *
	 * @param object    $row   Cart row.
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public function trigger( $row, $order ) {
		$this->setup_locale();
		$this->row                            = $row;
		$this->object                         = $order;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$sent                                 = $this->is_enabled() && $this->get_recipient()
			&& $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return $sent;
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	protected function args( $plain ) {
		return array(
			'order'              => $this->object,
			'row'                => $this->row ? $this->row : Plugin::dummy_row(),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => true,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->args( false ), '', $this->template_base );
	}

	/**
	 * Plain content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->args( true ), '', $this->template_base );
	}

	/**
	 * Settings fields: recipient, off by default.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields['enabled']['default'] = 'no';
		$this->form_fields                       = array_slice( $this->form_fields, 0, 1, true ) + array(
			'recipient' => array(
				'title'       => __( 'Recipient(s)', 'lean-cart-recovery' ),
				'type'        => 'text',
				/* translators: %s: admin email */
				'description' => sprintf( __( 'Enter recipients (comma separated). Defaults to %s.', 'lean-cart-recovery' ), '<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>' ),
				'placeholder' => '',
				'default'     => '',
				'desc_tip'    => true,
			),
		) + array_slice( $this->form_fields, 1, null, true );
	}
}
