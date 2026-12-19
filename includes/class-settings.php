<?php
/**
 * WooCommerce > Settings > Cart recovery.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Settings tab.
 */
class Settings extends \WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'lean_cart_recovery';
		$this->label = __( 'Cart recovery', 'lean-cart-recovery' );
		parent::__construct();
	}

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		$d     = Plugin::defaults();
		$p     = 'lean_cart_recovery_';
		$roles = wp_list_pluck( wp_roles()->roles, 'name' );
		$list  = admin_url( 'admin.php?page=lean-cart-recovery' );

		$settings = array(
			array(
				'title' => __( 'Abandoned carts', 'lean-cart-recovery' ),
				'type'  => 'title',
				/* translators: %s: URL of the abandoned carts list */
				'desc'  => sprintf( __( 'Carts are saved once a shopper enters a valid email on the checkout page (logged-in customers automatically). See them under <a href="%s">WooCommerce &gt; Abandoned carts</a>.', 'lean-cart-recovery' ), esc_url( $list ) ),
				'id'    => $p . 'general',
			),
			array(
				'title'   => __( 'Enable', 'lean-cart-recovery' ),
				'desc'    => __( 'Capture carts and send reminders', 'lean-cart-recovery' ),
				'id'      => $p . 'enabled',
				'type'    => 'checkbox',
				'default' => $d['enabled'],
			),
			array(
				'title'             => __( 'Abandoned after', 'lean-cart-recovery' ),
				'desc'              => __( 'minutes without activity', 'lean-cart-recovery' ),
				'id'                => $p . 'cutoff',
				'type'              => 'number',
				'default'           => $d['cutoff'],
				'css'               => 'width:80px',
				'custom_attributes' => array( 'min' => 5 ),
			),
			array(
				'title'   => __( 'Ignore roles', 'lean-cart-recovery' ),
				'desc'    => __( 'Carts of users with these roles are never saved.', 'lean-cart-recovery' ),
				'id'      => $p . 'ignored_roles',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'options' => array_map( 'translate_user_role', $roles ),
				'default' => $d['ignored_roles'],
			),
			array(
				'title'   => __( 'Privacy notice', 'lean-cart-recovery' ),
				'desc'    => __( 'Show a notice under the checkout email field', 'lean-cart-recovery' ),
				'id'      => $p . 'gdpr_notice',
				'type'    => 'checkbox',
				'default' => $d['gdpr_notice'],
			),
			array(
				'title'       => __( 'Notice text', 'lean-cart-recovery' ),
				'id'          => $p . 'gdpr_text',
				'type'        => 'textarea',
				'placeholder' => __( 'We save your email and cart so we can remind you if you do not finish your order.', 'lean-cart-recovery' ),
				'desc_tip'    => __( 'Leave empty to use the default (translated) text.', 'lean-cart-recovery' ),
				'css'         => 'min-height:60px',
			),
			array(
				'type' => 'sectionend',
				'id'   => $p . 'general',
			),
			array(
				'title' => __( 'Reminders', 'lean-cart-recovery' ),
				'type'  => 'title',
				'desc'  => __( 'Each reminder is a WooCommerce email: edit its subject and text, or turn it off, under WooCommerce &gt; Settings &gt; Emails. Delays count from the moment the cart was abandoned.', 'lean-cart-recovery' ),
				'id'    => $p . 'reminders',
			),
			array(
				'title'   => __( 'Number of reminders', 'lean-cart-recovery' ),
				'id'      => $p . 'steps',
				'type'    => 'select',
				'options' => array(
					1 => 1,
					2 => 2,
					3 => 3,
				),
				'default' => $d['steps'],
				'css'     => 'width:80px',
			),
		);

		for ( $i = 1; $i <= Plugin::MAX_STEPS; $i++ ) {
			$edit       = admin_url( 'admin.php?page=wc-settings&tab=email&section=lean_cart_recovery_reminder_' . $i );
			$settings[] = array(
				/* translators: %d: reminder number */
				'title'             => sprintf( __( 'Reminder %d: send after', 'lean-cart-recovery' ), $i ),
				/* translators: %s: URL of the email settings */
				'desc'              => sprintf( __( 'minutes after the cart was abandoned (60 = 1 hour, 1440 = 1 day). <a href="%s">Edit email</a>', 'lean-cart-recovery' ), esc_url( $edit ) ),
				'id'                => $p . "step_{$i}_delay",
				'type'              => 'number',
				'default'           => $d[ "step_{$i}_delay" ],
				'css'               => 'width:80px',
				'custom_attributes' => array( 'min' => 0 ),
			);
			$settings[] = array(
				/* translators: %d: reminder number */
				'title'             => sprintf( __( 'Reminder %d: discount', 'lean-cart-recovery' ), $i ),
				'desc'              => __( '% coupon (0 = no coupon)', 'lean-cart-recovery' ),
				'id'                => $p . "step_{$i}_discount",
				'type'              => 'number',
				'default'           => $d[ "step_{$i}_discount" ],
				'css'               => 'width:80px',
				'custom_attributes' => array(
					'min'  => 0,
					'max'  => 100,
					'step' => 'any',
				),
			);
		}

		return array_merge(
			$settings,
			array(
				array(
					'title'             => __( 'Coupon validity', 'lean-cart-recovery' ),
					'desc'              => __( 'days. Coupons are single-use and limited to the shopper\'s email.', 'lean-cart-recovery' ),
					'id'                => $p . 'coupon_days',
					'type'              => 'number',
					'default'           => $d['coupon_days'],
					'css'               => 'width:80px',
					'custom_attributes' => array( 'min' => 1 ),
				),
				array(
					'title'   => __( 'Restoring a cart', 'lean-cart-recovery' ),
					'desc'    => __( 'Replace the items already in the shopper\'s cart (otherwise the saved items are added)', 'lean-cart-recovery' ),
					'id'      => $p . 'replace_cart',
					'type'    => 'checkbox',
					'default' => $d['replace_cart'],
				),
				array(
					'type' => 'sectionend',
					'id'   => $p . 'reminders',
				),
				array(
					'title' => __( 'Data', 'lean-cart-recovery' ),
					'type'  => 'title',
					'id'    => $p . 'data',
				),
				array(
					'title'             => __( 'Keep carts for', 'lean-cart-recovery' ),
					'desc'              => __( 'days, then delete them', 'lean-cart-recovery' ),
					'id'                => $p . 'retention',
					'type'              => 'number',
					'default'           => $d['retention'],
					'css'               => 'width:80px',
					'custom_attributes' => array( 'min' => 1 ),
				),
				array(
					'type' => 'sectionend',
					'id'   => $p . 'data',
				),
			)
		);
	}
}
