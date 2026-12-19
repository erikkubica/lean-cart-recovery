<?php
/**
 * Reminder email sent to the shopper (base class; one subclass per step).
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Reminder email sent to the shopper.
 */
class Email_Reminder extends \WC_Email {

	/**
	 * Step number (1-3).
	 *
	 * @var int
	 */
	public $step = 1;

	/**
	 * Cart row being sent.
	 *
	 * @var object|null
	 */
	public $row;

	/**
	 * Coupon code for this reminder.
	 *
	 * @var string
	 */
	public $coupon = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'lean_cart_recovery_reminder_' . $this->step;
		$this->customer_email = true;
		/* translators: %d: reminder number */
		$this->title = sprintf( __( 'Abandoned cart reminder %d', 'lean-cart-recovery' ), $this->step );
		/* translators: %d: reminder number */
		$this->description    = sprintf( __( 'Reminder %d sent to shoppers who left items in their cart. Timing and discount are set under WooCommerce > Settings > Cart recovery.', 'lean-cart-recovery' ), $this->step );
		$this->template_html  = 'emails/lean-cart-recovery-reminder.php';
		$this->template_plain = 'emails/plain/lean-cart-recovery-reminder.php';
		$this->template_base  = LEAN_CART_RECOVERY_DIR . 'templates/';
		$this->placeholders   = array(
			'{customer_name}' => '',
			'{coupon_code}'   => '',
			'{discount}'      => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		$subjects = array(
			1 => __( 'Did you forget something?', 'lean-cart-recovery' ),
			2 => __( 'Your cart is still waiting for you', 'lean-cart-recovery' ),
			3 => __( 'Last reminder: your cart', 'lean-cart-recovery' ),
		);
		return $subjects[ $this->step ];
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		$headings = array(
			1 => __( 'You left something in your cart', 'lean-cart-recovery' ),
			2 => __( 'Still thinking it over?', 'lean-cart-recovery' ),
			3 => __( 'Your cart will not wait forever', 'lean-cart-recovery' ),
		);
		return $headings[ $this->step ];
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Questions about a product or delivery? Just reply to this email.', 'lean-cart-recovery' );
	}

	/**
	 * Fill placeholders from the current row.
	 */
	public function set_placeholders() {
		$steps                                 = Plugin::steps();
		$this->placeholders['{customer_name}'] = $this->row ? $this->row->first_name : '';
		$this->placeholders['{coupon_code}']   = $this->coupon;
		$this->placeholders['{discount}']      = isset( $steps[ $this->step ]['discount'] ) ? wc_format_localized_decimal( $steps[ $this->step ]['discount'] ) . '%' : '';
	}

	/**
	 * Send the reminder.
	 *
	 * @param object $row    Cart row.
	 * @param string $coupon Coupon code.
	 * @return bool
	 */
	public function trigger( $row, $coupon = '' ) {
		$this->row       = $row;
		$this->object    = $row;
		$this->recipient = $row->email;
		$this->coupon    = $coupon;
		$this->set_placeholders();
		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			return false;
		}
		return $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
	}

	/**
	 * Add a List-Unsubscribe header.
	 *
	 * @return string
	 */
	public function get_headers() {
		$headers = parent::get_headers();
		if ( $this->row && 'preview' !== $this->row->token ) {
			$headers .= 'List-Unsubscribe: <' . Plugin::link( $this->row, 'unsubscribe' ) . ">\r\n";
		}
		return $headers;
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	protected function args( $plain ) {
		$row = $this->row ? $this->row : Plugin::dummy_row();
		return array(
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'first_name'         => $row->first_name,
			'items'              => Plugin::email_items( $row ),
			'total'              => Plugin::price( $row->total, $row->currency ),
			'recovery_url'       => Plugin::link( $row ),
			'unsubscribe_url'    => Plugin::link( $row, 'unsubscribe' ),
			'coupon'             => $this->coupon,
			'discount'           => $this->placeholders['{discount}'],
			'step'               => $this->step,
			'row'                => $row,
			'sent_to_admin'      => false,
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
	 * Settings fields: describe the extra placeholders.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		/* translators: %s: placeholder list */
		$help = sprintf( __( 'Available placeholders: %s', 'lean-cart-recovery' ), '<code>{site_title}, {customer_name}, {coupon_code}, {discount}</code>' );
		foreach ( array( 'subject', 'heading', 'additional_content' ) as $key ) {
			if ( isset( $this->form_fields[ $key ] ) ) {
				$this->form_fields[ $key ]['description'] = $help;
			}
		}
	}
}
