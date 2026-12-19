<?php
/**
 * Front end: capture carts on checkout, restore them from links, unsubscribe.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Cart capture and recovery links.
 */
class Capture {

	/**
	 * Whether a cart sync is queued for shutdown.
	 *
	 * @var bool
	 */
	private static $queued = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'woocommerce_form_field_email', array( __CLASS__, 'notice' ), 10, 2 );
		add_action( 'wp_ajax_lean_cart_recovery_capture', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_lean_cart_recovery_capture', array( __CLASS__, 'ajax' ) );
		add_action( 'woocommerce_cart_updated', array( __CLASS__, 'cart_updated' ) );
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( __CLASS__, 'store_api' ) );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'store_api' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'links' ), 30 );
		// WooCommerce Multilingual: keep the shopper's currency in the capture request.
		add_filter(
			'wcml_multi_currency_ajax_actions',
			function ( $actions ) {
				$actions[] = 'lean_cart_recovery_capture';
				return $actions;
			}
		);
	}

	/**
	 * Whether the current visitor may be captured.
	 *
	 * @param string $email Email, if known.
	 * @return bool
	 */
	public static function should_capture( $email = '' ) {
		$roles = is_user_logged_in() ? (array) wp_get_current_user()->roles : array();
		$ok    = Plugin::enabled()
			&& ! array_intersect( $roles, (array) Plugin::option( 'ignored_roles' ) )
			&& ! ( $email && Plugin::is_unsubscribed( $email ) )
			/**
			 * Return true to never track the current visitor (e.g. honour a DNT / GPC header or a consent tool).
			 *
			 * @param bool $do_not_track Default false.
			 */
			&& ! apply_filters( 'lean_cart_recovery_do_not_track', false );
		/**
		 * Filters whether the current cart may be captured.
		 *
		 * @param bool   $ok    Whether to capture.
		 * @param string $email Shopper email ('' when not known yet).
		 */
		return (bool) apply_filters( 'lean_cart_recovery_should_capture', $ok, $email );
	}

	/**
	 * Load the capture script on the classic checkout page.
	 */
	public static function enqueue() {
		if ( ! is_checkout() || is_wc_endpoint_url() || ! self::should_capture() ) {
			return;
		}
		wp_enqueue_script( 'lean-cart-recovery', plugins_url( 'assets/capture.js', LEAN_CART_RECOVERY_FILE ), array(), LEAN_CART_RECOVERY_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'lean-cart-recovery',
			'leanCartRecovery',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'lean_cart_recovery_capture' ),
				'lang'  => (string) apply_filters( 'wpml_current_language', '' ),
			)
		);
	}

	/**
	 * GDPR notice under the checkout email field.
	 *
	 * @param string $field Field HTML.
	 * @param string $key   Field key.
	 * @return string
	 */
	public static function notice( $field, $key ) {
		if ( 'billing_email' !== $key || 'yes' !== Plugin::option( 'gdpr_notice' ) || ! is_checkout() || ! self::should_capture() ) {
			return $field;
		}
		$text = trim( (string) Plugin::option( 'gdpr_text' ) );
		$text = '' !== $text ? $text : __( 'We save your email and cart so we can remind you if you do not finish your order.', 'lean-cart-recovery' );
		/**
		 * Filters the notice shown under the checkout email field.
		 *
		 * @param string $text Notice text (HTML allowed: links).
		 */
		$text = apply_filters( 'lean_cart_recovery_gdpr_notice', $text );
		$html = '<small class="lean-cart-recovery-notice" style="display:block;margin-top:.25em;opacity:.8">' . wp_kses_post( $text ) . '</small>';
		$pos  = strrpos( $field, '</p>' );
		return false === $pos ? $field . $html : substr_replace( $field, $html . '</p>', $pos, 4 );
	}

	/**
	 * AJAX capture from the checkout email field.
	 */
	public static function ajax() {
		check_ajax_referer( 'lean_cart_recovery_capture', 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( null, 400 );
		}
		self::capture(
			$email,
			array(
				'first_name' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
				'phone'      => isset( $_POST['phone'] ) ? wc_sanitize_phone_number( wp_unslash( $_POST['phone'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				'lang'       => isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '',
			)
		);
		wp_send_json_success();
	}

	/**
	 * Block checkout: capture from the Store API customer update.
	 *
	 * The block checkout has no GDPR notice under its email field, so this only runs when the notice
	 * is turned off, unless the lean_cart_recovery_capture_block_checkout filter says otherwise.
	 *
	 * @param \WC_Customer $customer Customer.
	 */
	public static function store_api( $customer ) {
		if ( ! apply_filters( 'lean_cart_recovery_capture_block_checkout', 'yes' !== Plugin::option( 'gdpr_notice' ) ) ) {
			return;
		}
		$email = $customer->get_billing_email();
		if ( is_email( $email ) ) {
			self::capture(
				$email,
				array(
					'first_name' => $customer->get_billing_first_name(),
					'phone'      => $customer->get_billing_phone(),
				)
			);
		}
	}

	/**
	 * Store (or refresh) the current cart for an email.
	 *
	 * @param string $email Email.
	 * @param array  $data  first_name, phone, lang.
	 * @return int Row id or 0.
	 */
	public static function capture( $email, array $data = array() ) {
		$cart    = WC()->cart;
		$session = WC()->session;
		if ( ! $cart || ! $session || $cart->is_empty() || ! self::should_capture( $email ) ) {
			return 0;
		}
		if ( ! $session->has_session() ) {
			$session->set_customer_session_cookie( true );
		}
		$key  = (string) $session->get_customer_id();
		$rows = Plugin::find_open( 'session_key', $key );
		$row  = $rows ? $rows[0] : null;
		$id   = (int) $session->get( 'lean_cart_recovery_id' );
		if ( $id && ( ! $row || $row->id !== $id ) ) {
			$own = Plugin::get( $id );
			$row = $own && in_array( $own->status, Plugin::OPEN, true ) ? $own : $row;
		}
		if ( ! $row ) {
			$rows = Plugin::find_open( 'email', $email );
			$row  = $rows ? $rows[0] : null;
		}

		$langs  = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$lang   = isset( $data['lang'] ) ? (string) $data['lang'] : '';
		$locale = get_locale();
		if ( is_array( $langs ) && $langs ) {
			$lang   = isset( $langs[ $lang ] ) ? $lang : (string) apply_filters( 'wpml_current_language', '' );
			$locale = isset( $langs[ $lang ]['default_locale'] ) ? $langs[ $lang ]['default_locale'] : $locale;
		} else {
			$lang = '';
		}

		$fields = array_merge(
			self::cart_fields(),
			array_filter(
				array(
					'first_name' => isset( $data['first_name'] ) ? substr( (string) $data['first_name'], 0, 100 ) : '',
					'phone'      => isset( $data['phone'] ) ? substr( (string) $data['phone'], 0, 40 ) : '',
				)
			),
			array(
				'email'       => $email,
				'user_id'     => get_current_user_id(),
				'session_key' => $key,
				'lang'        => $lang,
				'locale'      => $locale,
			)
		);
		if ( $row ) {
			$id = $row->id;
			Plugin::update( $id, $fields );
			if ( 'abandoned' === $row->status ) {
				Plugin::log( $id, 'returned' );
			}
		} else {
			$id = Plugin::insert(
				$fields + array(
					'token'   => wp_generate_password( 32, false ),
					'created' => Plugin::now(),
					'meta'    => array( 'events' => array() ),
				)
			);
			Plugin::log( $id, 'captured' );
		}
		$session->set( 'lean_cart_recovery_id', $id );
		/**
		 * Fires after a cart was captured or refreshed.
		 *
		 * @param int $id Cart row id.
		 */
		do_action( 'lean_cart_recovery_captured', $id );
		return $id;
	}

	/**
	 * Snapshot of the current cart as table columns.
	 *
	 * @return array
	 */
	private static function cart_fields() {
		$skip  = array_flip( array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax' ) );
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$extra   = array_filter(
				array_diff_key( $item, $skip ),
				function ( $value ) {
					return is_scalar( $value ) || ( is_array( $value ) && false !== wp_json_encode( $value ) );
				}
			);
			$items[] = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => (int) $item['variation_id'],
				'quantity'     => (float) $item['quantity'],
				'variation'    => (array) $item['variation'],
				'data'         => $extra,
				'name'         => $item['data'] instanceof \WC_Product ? $item['data']->get_name() : '',
				'line_total'   => (float) $item['line_total'],
				'line_tax'     => (float) $item['line_tax'],
			);
		}
		return array(
			/**
			 * Filters the stored cart snapshot.
			 *
			 * @param array $items Items.
			 */
			'cart'     => apply_filters( 'lean_cart_recovery_cart_snapshot', $items ),
			'total'    => (float) WC()->cart->get_total( 'edit' ),
			'currency' => get_woocommerce_currency(),
			'status'   => 'open',
			'updated'  => Plugin::now(),
		);
	}

	/**
	 * Queue a cart sync for the end of the request.
	 */
	public static function cart_updated() {
		if ( ! self::$queued && Plugin::enabled() ) {
			self::$queued = true;
			add_action( 'shutdown', array( __CLASS__, 'sync' ), 1 );
		}
	}

	/**
	 * Refresh the captured row with the current cart, or capture logged-in customers.
	 */
	public static function sync() {
		$session = WC()->session;
		$cart    = WC()->cart;
		if ( ! $session || ! $cart ) {
			return;
		}
		$id  = (int) $session->get( 'lean_cart_recovery_id' );
		$row = $id ? Plugin::get( $id ) : null;
		if ( $row && in_array( $row->status, Plugin::OPEN, true ) ) {
			if ( $cart->is_empty() ) {
				if ( 'open' === $row->status && ! $row->steps_sent ) {
					Plugin::delete( array( $id ) );
				} else {
					Plugin::unschedule( $id );
					Plugin::log( $id, 'emptied', '', array( 'status' => 'expired' ) );
				}
				$session->set( 'lean_cart_recovery_id', null );
				return;
			}
			$fields = self::cart_fields();
			if ( 'open' === $row->status && wp_json_encode( $fields['cart'] ) === wp_json_encode( $row->cart ) && strtotime( $row->updated . ' UTC' ) > time() - MINUTE_IN_SECONDS ) {
				return; // Nothing changed, refreshed recently.
			}
			Plugin::update( $id, $fields + array( 'session_key' => (string) $session->get_customer_id() ) );
			if ( 'abandoned' === $row->status ) {
				Plugin::log( $id, 'returned' );
			}
			return;
		}
		if ( $id ) {
			$session->set( 'lean_cart_recovery_id', null );
		}
		if ( is_user_logged_in() && ! $cart->is_empty() && WC()->customer ) {
			$user  = wp_get_current_user();
			$email = WC()->customer->get_billing_email() ? WC()->customer->get_billing_email() : $user->user_email;
			if ( is_email( $email ) ) {
				self::capture( $email, array( 'first_name' => WC()->customer->get_billing_first_name() ? WC()->customer->get_billing_first_name() : $user->first_name ) );
			}
		}
	}

	/**
	 * Handle recovery and unsubscribe links.
	 */
	public static function links() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Token links from emails; the token is the secret.
		if ( isset( $_GET['lean-cart-recovery'] ) ) {
			self::recover( sanitize_text_field( wp_unslash( $_GET['lean-cart-recovery'] ) ) );
		} elseif ( isset( $_GET['lean-cart-recovery-unsubscribe'] ) ) {
			self::unsubscribe( sanitize_text_field( wp_unslash( $_GET['lean-cart-recovery-unsubscribe'] ) ) );
		}
		// phpcs:enable
	}

	/**
	 * Restore a cart from its token and redirect to checkout.
	 *
	 * @param string $token Token.
	 */
	private static function recover( $token ) {
		$row = Plugin::get_by_token( $token );
		if ( ! WC()->session || ! WC()->cart ) {
			return;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		nocache_headers();
		// Totals of this request may be in another currency than the restored cart: the checkout refreshes the row.
		self::$queued = true;
		remove_action( 'shutdown', array( __CLASS__, 'sync' ), 1 );
		if ( ! $row || ! in_array( $row->status, Plugin::OPEN, true ) ) {
			wc_add_notice( __( 'This cart link has expired. Your cart may already have been ordered or removed.', 'lean-cart-recovery' ), 'notice' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}
		$cart = WC()->cart;
		if ( ! $cart->is_empty() && 'yes' === Plugin::option( 'replace_cart' ) ) {
			$cart->empty_cart();
		}
		$existing = array_keys( $cart->get_cart() );
		foreach ( $row->cart as $item ) {
			/**
			 * Filters the cart item data restored for an item.
			 *
			 * @param array  $data Cart item data captured at checkout.
			 * @param array  $item Stored item.
			 * @param object $row  Cart row.
			 */
			$data      = (array) apply_filters( 'lean_cart_recovery_cart_item_data', (array) $item['data'], $item, $row );
			$variation = (array) $item['variation'];
			$cart_id   = $cart->generate_cart_id( $item['product_id'], $item['variation_id'], $variation, $data );
			if ( ! in_array( $cart_id, $existing, true ) ) {
				$cart->add_to_cart( $item['product_id'], $item['quantity'], $item['variation_id'], $variation, $data );
			}
		}
		$customer = WC()->customer;
		if ( $customer ) {
			$customer->set_billing_email( $customer->get_billing_email() ? $customer->get_billing_email() : $row->email );
			$customer->set_billing_first_name( $customer->get_billing_first_name() ? $customer->get_billing_first_name() : $row->first_name );
			$customer->set_billing_phone( $customer->get_billing_phone() ? $customer->get_billing_phone() : $row->phone );
			$customer->save();
		}
		$coupons = isset( $row->meta['coupons'] ) ? array_filter( (array) $row->meta['coupons'] ) : array();
		if ( $coupons && ! $cart->has_discount( end( $coupons ) ) ) {
			$cart->apply_coupon( end( $coupons ) );
		}
		global $woocommerce_wpml;
		if ( $row->currency && isset( $woocommerce_wpml->multi_currency ) && is_callable( array( $woocommerce_wpml->multi_currency, 'set_client_currency' ) ) ) {
			$woocommerce_wpml->multi_currency->set_client_currency( $row->currency );
		}
		WC()->session->set( 'lean_cart_recovery_id', $row->id );
		WC()->session->set( 'lean_cart_recovery_clicked', $row->id );
		Plugin::log( $row->id, 'clicked' );

		$url = wc_get_checkout_url();
		if ( $row->lang ) {
			$url = apply_filters( 'wpml_permalink', $url, $row->lang );
		}
		/**
		 * Filters where a recovered cart is sent.
		 *
		 * @param string $url Checkout URL.
		 * @param object $row Cart row.
		 */
		wp_safe_redirect( apply_filters( 'lean_cart_recovery_redirect', $url, $row ) );
		exit;
	}

	/**
	 * Opt the email of a token out of reminders.
	 *
	 * @param string $token Token.
	 */
	private static function unsubscribe( $token ) {
		$row = Plugin::get_by_token( $token );
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		nocache_headers();
		if ( $row ) {
			Plugin::unsubscribe( $row->email );
			wc_add_notice( __( 'You have been unsubscribed. We will not send you any more cart reminders.', 'lean-cart-recovery' ) );
		} else {
			wc_add_notice( __( 'This unsubscribe link is not valid.', 'lean-cart-recovery' ), 'error' );
		}
		$url = wc_get_page_permalink( 'shop' );
		wp_safe_redirect( $row && $row->lang ? apply_filters( 'wpml_permalink', $url, $row->lang ) : $url );
		exit;
	}
}
