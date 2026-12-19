<?php
/**
 * Core: settings, storage, scheduler, reminders and order matching.
 *
 * @package LeanCartRecovery
 */

namespace LeanCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin core.
 */
class Plugin {

	const DB_VERSION = '1';
	const GROUP      = 'lean-cart-recovery';
	const MAX_STEPS  = 3;
	const OPEN       = array( 'open', 'abandoned' );

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'lean_cart_recovery_tick', array( __CLASS__, 'tick' ) );
		add_action( 'lean_cart_recovery_send', array( __CLASS__, 'send' ), 10, 2 );
		add_action( 'lean_cart_recovery_purge', array( __CLASS__, 'purge' ) );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'emails' ) );
		add_filter( 'woocommerce_prepare_email_for_preview', array( __CLASS__, 'preview' ) );
		add_filter( 'woocommerce_get_settings_pages', array( __CLASS__, 'settings_page' ) );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'order_placed' ), 20 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_placed' ), 20 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed' ), 20 );
	}

	/* ------------------------------------------------------------------ Settings */

	/**
	 * Default option values (stored as lean_cart_recovery_{key}).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'         => 'yes',
			'cutoff'          => 60,
			'ignored_roles'   => array( 'administrator', 'shop_manager' ),
			'gdpr_notice'     => 'yes',
			'gdpr_text'       => '',
			'steps'           => 2,
			'step_1_delay'    => 60,
			'step_2_delay'    => 1440,
			'step_3_delay'    => 4320,
			'step_1_discount' => 0,
			'step_2_discount' => 0,
			'step_3_discount' => 0,
			'coupon_days'     => 7,
			'replace_cart'    => 'no',
			'retention'       => 90,
		);
	}

	/**
	 * Read a setting.
	 *
	 * @param string $key Setting key without prefix.
	 * @return mixed
	 */
	public static function option( $key ) {
		$defaults = self::defaults();
		return get_option( 'lean_cart_recovery_' . $key, isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
	}

	/**
	 * Whether capturing and reminders are on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return 'yes' === self::option( 'enabled' );
	}

	/**
	 * Reminder steps: step number => delay (minutes after abandonment) and discount (%).
	 *
	 * @return array
	 */
	public static function steps() {
		$steps = array();
		$count = max( 1, min( self::MAX_STEPS, (int) self::option( 'steps' ) ) );
		for ( $i = 1; $i <= $count; $i++ ) {
			$steps[ $i ] = array(
				'delay'    => max( 0, (int) self::option( "step_{$i}_delay" ) ),
				'discount' => max( 0, min( 100, (float) self::option( "step_{$i}_discount" ) ) ),
			);
		}
		/**
		 * Filters the reminder sequence. Keys are step numbers (1-3), values arrays with delay (minutes) and discount (%).
		 *
		 * @param array $steps Steps.
		 */
		$steps = (array) apply_filters( 'lean_cart_recovery_steps', $steps );
		return array_intersect_key( $steps, array_flip( range( 1, self::MAX_STEPS ) ) );
	}

	/**
	 * Register the settings tab.
	 *
	 * @param array $pages Settings pages.
	 * @return array
	 */
	public static function settings_page( $pages ) {
		require_once LEAN_CART_RECOVERY_DIR . 'includes/class-settings.php';
		$pages[] = new Settings();
		return $pages;
	}

	/* ------------------------------------------------------------------ Install */

	/**
	 * Activation.
	 */
	public static function activate() {
		self::install();
		delete_transient( 'lean_cart_recovery_scheduled' );
	}

	/**
	 * Deactivation: stop the scheduler (data stays).
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( 'lean_cart_recovery_tick', 'lean_cart_recovery_purge', 'lean_cart_recovery_send' ) as $hook ) {
				as_unschedule_all_actions( $hook, null, self::GROUP );
			}
		}
		delete_transient( 'lean_cart_recovery_scheduled' );
	}

	/**
	 * Create or update the table when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'lean_cart_recovery_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
		load_plugin_textdomain( 'lean-cart-recovery', false, dirname( plugin_basename( LEAN_CART_RECOVERY_FILE ) ) . '/languages' );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lean_cart_recovery';
	}

	/**
	 * Create the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(64) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			email varchar(190) NOT NULL,
			first_name varchar(100) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			session_key varchar(100) NOT NULL DEFAULT '',
			cart longtext NOT NULL,
			total decimal(19,4) NOT NULL DEFAULT 0,
			currency varchar(10) NOT NULL DEFAULT '',
			lang varchar(20) NOT NULL DEFAULT '',
			locale varchar(20) NOT NULL DEFAULT '',
			steps_sent tinyint(3) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_total decimal(19,4) NOT NULL DEFAULT 0,
			meta longtext NOT NULL,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			abandoned_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY status_updated (status,updated),
			KEY email (email),
			KEY session_key (session_key)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'lean_cart_recovery_db_version', self::DB_VERSION );
	}

	/**
	 * Make sure the recurring jobs exist (checked at most once a day).
	 */
	public static function schedule() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || get_transient( 'lean_cart_recovery_scheduled' ) ) {
			return;
		}
		/**
		 * Filters how often (seconds) carts are checked for abandonment and due reminders.
		 *
		 * @param int $interval Seconds, default 15 minutes.
		 */
		$interval = (int) apply_filters( 'lean_cart_recovery_tick_interval', 15 * MINUTE_IN_SECONDS );
		if ( ! as_has_scheduled_action( 'lean_cart_recovery_tick', array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, $interval, 'lean_cart_recovery_tick', array(), self::GROUP, true );
		}
		if ( ! as_has_scheduled_action( 'lean_cart_recovery_purge', array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'lean_cart_recovery_purge', array(), self::GROUP, true );
		}
		set_transient( 'lean_cart_recovery_scheduled', 1, DAY_IN_SECONDS );
	}

	/* ------------------------------------------------------------------ Storage */

	/**
	 * Current GMT time in MySQL format.
	 *
	 * @param int $offset Seconds to add.
	 * @return string
	 */
	public static function now( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $offset );
	}

	/**
	 * Decode a raw row.
	 *
	 * @param object|null $row Row.
	 * @return object|null
	 */
	private static function hydrate( $row ) {
		if ( $row ) {
			$row->id         = (int) $row->id;
			$row->steps_sent = (int) $row->steps_sent;
			$row->cart       = (array) json_decode( $row->cart, true );
			$row->meta       = (array) json_decode( $row->meta, true );
		}
		return $row;
	}

	/**
	 * Get a cart row.
	 *
	 * @param int $id Row id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Get a row by its secret token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || strlen( $token ) < 20 ) {
			return null;
		}
		$row = self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', self::table(), $token ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return ( $row && hash_equals( $row->token, $token ) ) ? $row : null;
	}

	/**
	 * Open or abandoned rows by session key or email.
	 *
	 * @param string $column session_key or email.
	 * @param string $value  Value.
	 * @return object[]
	 */
	public static function find_open( $column, $value ) {
		global $wpdb;
		if ( '' === (string) $value || ! in_array( $column, array( 'session_key', 'email' ), true ) ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE %i = %s AND status IN ('open','abandoned') ORDER BY id DESC", self::table(), $column, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( array( __CLASS__, 'hydrate' ), $rows );
	}

	/**
	 * Insert a row.
	 *
	 * @param array $data Columns.
	 * @return int
	 */
	public static function insert( array $data ) {
		global $wpdb;
		$wpdb->insert( self::table(), self::encode( $data ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Row id.
	 * @param array $data Columns.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$wpdb->update( self::table(), self::encode( $data ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete rows.
	 *
	 * @param int[] $ids Row ids.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$count = 0;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			self::unschedule( $id );
			$count += (int) $wpdb->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $count;
	}

	/**
	 * JSON-encode array columns.
	 *
	 * @param array $data Columns.
	 * @return array
	 */
	private static function encode( array $data ) {
		foreach ( array( 'cart', 'meta' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$data[ $key ] = wp_json_encode( $data[ $key ] );
			}
		}
		return $data;
	}

	/**
	 * Append an event to a row's timeline.
	 *
	 * @param int    $id     Row id.
	 * @param string $event  Event key.
	 * @param string $detail Detail.
	 * @param array  $extra  Extra columns to update together.
	 */
	public static function log( $id, $event, $detail = '', array $extra = array() ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return;
		}
		$meta             = $row->meta;
		$meta['events']   = isset( $meta['events'] ) ? array_slice( (array) $meta['events'], -49 ) : array();
		$meta['events'][] = array( time(), $event, (string) $detail );
		self::update( $id, array_merge( $extra, array( 'meta' => $meta ) ) );
	}

	/* ------------------------------------------------------------------ Unsubscribe list */

	/**
	 * Hash an email for the opt-out list.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private static function hash( $email ) {
		return hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * Whether an email opted out.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function is_unsubscribed( $email ) {
		return in_array( self::hash( $email ), (array) get_option( 'lean_cart_recovery_unsubscribed', array() ), true );
	}

	/**
	 * Opt an email out and stop its reminders.
	 *
	 * @param string $email Email.
	 */
	public static function unsubscribe( $email ) {
		global $wpdb;
		$list = (array) get_option( 'lean_cart_recovery_unsubscribed', array() );
		if ( ! in_array( self::hash( $email ), $list, true ) ) {
			$list[] = self::hash( $email );
			update_option( 'lean_cart_recovery_unsubscribed', $list, false );
		}
		foreach ( self::find_open( 'email', $email ) as $row ) {
			self::unschedule( $row->id );
			self::log( $row->id, 'unsubscribed', '', array( 'status' => 'unsubscribed' ) );
		}
	}

	/* ------------------------------------------------------------------ Scheduler */

	/**
	 * Mark idle carts abandoned, queue due reminders, expire finished ones.
	 */
	public static function tick() {
		global $wpdb;
		if ( ! self::enabled() ) {
			return;
		}
		$table  = self::table();
		$cutoff = max( 1, (int) self::option( 'cutoff' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'abandoned', abandoned_at = DATE_ADD(updated, INTERVAL %d MINUTE) WHERE status = 'open' AND updated < %s", $table, $cutoff, self::now( -$cutoff * MINUTE_IN_SECONDS ) ) );

		$steps = self::steps();
		/**
		 * Filters how long (seconds) after the last reminder is due an abandoned cart expires.
		 *
		 * @param int $seconds Default 7 days.
		 */
		$expire = (int) apply_filters( 'lean_cart_recovery_expire_after', 7 * DAY_IN_SECONDS );
		$last   = $steps ? max( wp_list_pluck( $steps, 'delay' ) ) * MINUTE_IN_SECONDS : 0;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT id, steps_sent, abandoned_at FROM %i WHERE status = 'abandoned' ORDER BY id LIMIT 2000", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $rows as $row ) {
			$since = time() - strtotime( $row->abandoned_at . ' UTC' );
			$due   = 0;
			foreach ( $steps as $step => $config ) {
				if ( $step > (int) $row->steps_sent && $since >= $config['delay'] * MINUTE_IN_SECONDS ) {
					$due = $step; // Latest due step only: never burst several reminders at once.
				}
			}
			if ( $due ) {
				$args = array( (int) $row->id, $due );
				if ( ! as_has_scheduled_action( 'lean_cart_recovery_send', $args, self::GROUP ) ) {
					as_enqueue_async_action( 'lean_cart_recovery_send', $args, self::GROUP, true );
				}
			} elseif ( $since > $last + $expire ) {
				self::log( (int) $row->id, 'expired', '', array( 'status' => 'expired' ) );
			}
		}
	}

	/**
	 * Send one reminder step (Action Scheduler job). Idempotent.
	 *
	 * @param int $id   Row id.
	 * @param int $step Step number.
	 * @return bool Sent.
	 */
	public static function send( $id, $step ) {
		global $wpdb;
		$step = (int) $step;
		$row  = self::get( (int) $id );
		if ( ! $row || 'abandoned' !== $row->status || $row->steps_sent >= $step ) {
			return false;
		}
		if ( self::is_unsubscribed( $row->email ) ) {
			self::log( $row->id, 'unsubscribed', '', array( 'status' => 'unsubscribed' ) );
			return false;
		}
		// Claim the step first so a retry or a parallel runner can never send it twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET steps_sent = %d WHERE id = %d AND status = 'abandoned' AND steps_sent < %d", self::table(), $step, $row->id, $step ) );
		if ( ! $claimed ) {
			return false;
		}
		$emails = WC()->mailer()->get_emails();
		$email  = isset( $emails[ 'Lean_Cart_Recovery_Reminder_' . $step ] ) ? $emails[ 'Lean_Cart_Recovery_Reminder_' . $step ] : null;
		if ( ! $email || ! $email->is_enabled() ) {
			self::log( $row->id, 'skipped', (string) $step );
			return false;
		}
		$coupon  = self::coupon( $row, $step );
		$restore = self::switch_language( $row );
		$email->init_settings(); // Reload settings so translated (WPML admin text) values apply.
		$sent = $email->trigger( self::get( $row->id ), $coupon );
		$restore();
		$email->init_settings();
		self::log( $row->id, $sent ? 'email_sent' : 'email_failed', (string) $step );
		return (bool) $sent;
	}

	/**
	 * Cancel queued reminders of a row.
	 *
	 * @param int $id Row id.
	 */
	public static function unschedule( $id ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			for ( $step = 1; $step <= self::MAX_STEPS; $step++ ) {
				as_unschedule_all_actions( 'lean_cart_recovery_send', array( (int) $id, $step ), self::GROUP );
			}
		}
	}

	/**
	 * Delete old rows and expired unused reminder coupons.
	 *
	 * @param int|null $days Keep rows updated within this many days.
	 * @return int Rows deleted.
	 */
	public static function purge( $days = null ) {
		global $wpdb;
		$days = null === $days ? (int) self::option( 'retention' ) : (int) $days;
		if ( $days < 1 ) {
			return 0;
		}
		$ids     = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE updated < %s', self::table(), self::now( -$days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$coupons = get_posts(
			array(
				'post_type'   => 'shop_coupon',
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => 100,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array( 'key' => '_lean_cart_recovery' ),
					array(
						'key'     => 'date_expires',
						'value'   => time(),
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $coupons as $coupon_id ) {
			$coupon = new \WC_Coupon( $coupon_id );
			if ( ! $coupon->get_usage_count() ) {
				$coupon->delete( true );
			}
		}
		return self::delete( $ids );
	}

	/* ------------------------------------------------------------------ Coupons, links, language */

	/**
	 * Get or create the step's single-use coupon (if the step has a discount).
	 *
	 * @param object $row  Row.
	 * @param int    $step Step.
	 * @return string Coupon code or ''.
	 */
	public static function coupon( $row, $step ) {
		$steps   = self::steps();
		$percent = isset( $steps[ $step ]['discount'] ) ? (float) $steps[ $step ]['discount'] : 0;
		if ( $percent <= 0 ) {
			return '';
		}
		if ( ! empty( $row->meta['coupons'][ $step ] ) ) {
			return $row->meta['coupons'][ $step ];
		}
		$code   = strtoupper( 'cr-' . wp_generate_password( 8, false ) );
		$coupon = new \WC_Coupon();
		$coupon->set_code( apply_filters( 'lean_cart_recovery_coupon_code', $code, $row, $step ) );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( $percent );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_email_restrictions( array( $row->email ) );
		$coupon->set_date_expires( time() + max( 1, (int) self::option( 'coupon_days' ) ) * DAY_IN_SECONDS );
		/* translators: %d: abandoned cart id */
		$coupon->set_description( sprintf( __( 'Abandoned cart #%d reminder', 'lean-cart-recovery' ), $row->id ) );
		$coupon->update_meta_data( '_lean_cart_recovery', $row->id );
		/**
		 * Filters the reminder coupon before it is saved.
		 *
		 * @param \WC_Coupon $coupon Coupon.
		 * @param object     $row    Cart row.
		 * @param int        $step   Step.
		 */
		$coupon = apply_filters( 'lean_cart_recovery_coupon', $coupon, $row, $step );
		$coupon->save();
		$meta                     = $row->meta;
		$meta['coupons'][ $step ] = $coupon->get_code();
		self::update( $row->id, array( 'meta' => $meta ) );
		$row->meta = $meta;
		return $coupon->get_code();
	}

	/**
	 * Recovery or unsubscribe link.
	 *
	 * @param object $row  Row.
	 * @param string $type recover|unsubscribe.
	 * @return string
	 */
	public static function link( $row, $type = 'recover' ) {
		$param = 'unsubscribe' === $type ? 'lean-cart-recovery-unsubscribe' : 'lean-cart-recovery';
		return add_query_arg( $param, rawurlencode( $row->token ), home_url( '/' ) );
	}

	/**
	 * Switch WPML language and locale to the cart's; returns a restore callback.
	 *
	 * @param object $row Row.
	 * @return callable
	 */
	public static function switch_language( $row ) {
		$previous = apply_filters( 'wpml_current_language', null );
		if ( $row->lang ) {
			do_action( 'wpml_switch_language', $row->lang );
		}
		$switched = $row->locale && switch_to_locale( $row->locale );
		if ( $switched ) {
			add_filter( 'plugin_locale', 'get_locale' );
			WC()->load_plugin_textdomain();
			load_plugin_textdomain( 'lean-cart-recovery', false, dirname( plugin_basename( LEAN_CART_RECOVERY_FILE ) ) . '/languages' );
		}
		return function () use ( $row, $previous, $switched ) {
			if ( $switched ) {
				restore_previous_locale();
				remove_filter( 'plugin_locale', 'get_locale' );
				WC()->load_plugin_textdomain();
			}
			if ( $row->lang ) {
				do_action( 'wpml_switch_language', $previous );
			}
		};
	}

	/**
	 * Cart items prepared for the email (in the current language, cart currency).
	 *
	 * @param object $row Row.
	 * @return array
	 */
	public static function email_items( $row ) {
		$items = array();
		$incl  = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		foreach ( $row->cart as $item ) {
			$id      = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'];
			$type    = ! empty( $item['variation_id'] ) ? 'product_variation' : 'product';
			$product = wc_get_product( apply_filters( 'wpml_object_id', $id, $type, true, $row->lang ? $row->lang : null ) );
			$total   = (float) ( isset( $item['line_total'] ) ? $item['line_total'] : 0 ) + ( $incl ? (float) ( isset( $item['line_tax'] ) ? $item['line_tax'] : 0 ) : 0 );
			$image   = $product ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
			$items[] = array(
				'product'  => $product,
				'name'     => $product ? $product->get_name() : ( isset( $item['name'] ) ? $item['name'] : '' ),
				'quantity' => (int) $item['quantity'],
				'image'    => $image ? $image : wc_placeholder_img_src( 'woocommerce_thumbnail' ),
				'url'      => $product ? $product->get_permalink() : '',
				'total'    => self::price( $total, $row->currency ),
			);
		}
		/**
		 * Filters the cart items listed in reminder emails.
		 *
		 * @param array  $items Items (product, name, quantity, image, url, total HTML).
		 * @param object $row   Cart row.
		 */
		return apply_filters( 'lean_cart_recovery_email_cart_items', $items, $row );
	}

	/**
	 * Format an amount in a given currency (with WooCommerce Multilingual's per-currency format when available).
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 * @return string HTML.
	 */
	public static function price( $amount, $currency ) {
		global $woocommerce_wpml;
		$args = array( 'currency' => $currency );
		if ( $currency && isset( $woocommerce_wpml->multi_currency->prices ) && is_callable( array( $woocommerce_wpml->multi_currency->prices, 'filter_wc_price_args' ) ) ) {
			$args = $woocommerce_wpml->multi_currency->prices->filter_wc_price_args( $args );
		}
		return wc_price( $amount, $args );
	}

	/**
	 * Sample row for email previews.
	 *
	 * @return object
	 */
	public static function dummy_row() {
		$cart = array();
		foreach ( wc_get_products(
			array(
				'limit'  => 2,
				'status' => 'publish',
				'type'   => array( 'simple' ),
			)
		) as $product ) {
			$cart[] = array(
				'product_id' => $product->get_id(),
				'quantity'   => 1,
				'line_total' => (float) $product->get_price(),
			);
		}
		return (object) array(
			'id'         => 0,
			'token'      => 'preview',
			'email'      => 'customer@example.com',
			'first_name' => 'John',
			'cart'       => $cart,
			'total'      => array_sum( wp_list_pluck( $cart, 'line_total' ) ),
			'currency'   => get_woocommerce_currency(),
			'lang'       => '',
			'locale'     => '',
			'steps_sent' => 1,
			'status'     => 'abandoned',
			'meta'       => array(),
		);
	}

	/* ------------------------------------------------------------------ Emails */

	/**
	 * Register the WooCommerce emails.
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public static function emails( $emails ) {
		foreach ( array( 'email-reminder', 'email-reminder-1', 'email-reminder-2', 'email-reminder-3', 'email-recovered' ) as $file ) {
			require_once LEAN_CART_RECOVERY_DIR . "includes/class-{$file}.php";
		}
		$emails['Lean_Cart_Recovery_Reminder_1'] = new Email_Reminder_1();
		$emails['Lean_Cart_Recovery_Reminder_2'] = new Email_Reminder_2();
		$emails['Lean_Cart_Recovery_Reminder_3'] = new Email_Reminder_3();
		$emails['Lean_Cart_Recovery_Recovered']  = new Email_Recovered();
		return $emails;
	}

	/**
	 * Give our emails sample data in WooCommerce's email preview.
	 *
	 * @param \WC_Email $email Email.
	 * @return \WC_Email
	 */
	public static function preview( $email ) {
		if ( $email instanceof Email_Reminder ) {
			$steps         = self::steps();
			$email->row    = self::dummy_row();
			$email->coupon = empty( $steps[ $email->step ]['discount'] ) ? '' : 'CR-PREVIEW';
			$email->set_placeholders();
		} elseif ( $email instanceof Email_Recovered ) {
			$email->row = self::dummy_row();
		}
		return $email;
	}

	/* ------------------------------------------------------------------ Orders */

	/**
	 * Close matching carts when an order is placed.
	 *
	 * @param int|\WC_Order $order Order or id.
	 */
	public static function order_placed( $order ) {
		static $done = array();
		$order       = $order instanceof \WC_Order ? $order : wc_get_order( $order );
		if ( ! $order instanceof \WC_Order || isset( $done[ $order->get_id() ] ) || 'checkout-draft' === $order->get_status() ) {
			return;
		}
		$session = function_exists( 'WC' ) && WC()->session ? WC()->session : null;
		$rows    = array();
		if ( $session && $session->get( 'lean_cart_recovery_id' ) ) {
			$row = self::get( (int) $session->get( 'lean_cart_recovery_id' ) );
			if ( $row && in_array( $row->status, self::OPEN, true ) ) {
				$rows[ $row->id ] = $row;
			}
		}
		$email = $order->get_billing_email();
		if ( ! $rows && ! $email ) {
			return;
		}
		$done[ $order->get_id() ] = true;
		foreach ( self::find_open( 'email', $email ) as $row ) {
			$rows[ $row->id ] = $row;
		}
		$clicked = $session ? (int) $session->get( 'lean_cart_recovery_clicked' ) : 0;
		foreach ( $rows as $row ) {
			self::unschedule( $row->id );
			$recovered = $row->id === $clicked || $row->steps_sent > 0;
			self::log(
				$row->id,
				$recovered ? 'recovered' : 'converted',
				(string) $order->get_id(),
				array(
					'status'      => $recovered ? 'recovered' : 'converted',
					'order_id'    => $order->get_id(),
					'order_total' => $recovered ? (float) $order->get_total() : 0,
					'currency'    => $recovered ? $order->get_currency() : $row->currency,
				)
			);
			if ( $recovered ) {
				/* translators: %d: abandoned cart id */
				$order->add_order_note( sprintf( __( 'Recovered abandoned cart #%d.', 'lean-cart-recovery' ), $row->id ) );
				$emails = WC()->mailer()->get_emails();
				if ( isset( $emails['Lean_Cart_Recovery_Recovered'] ) ) {
					$emails['Lean_Cart_Recovery_Recovered']->trigger( self::get( $row->id ), $order );
				}
				/**
				 * Fires when an abandoned cart is recovered.
				 *
				 * @param int       $id    Cart row id.
				 * @param \WC_Order $order Order.
				 */
				do_action( 'lean_cart_recovery_recovered', $row->id, $order );
			}
		}
		if ( $session ) {
			$session->set( 'lean_cart_recovery_id', null );
			$session->set( 'lean_cart_recovery_clicked', null );
		}
	}

	/**
	 * Abandoned / recovered counts and recovered revenue per currency for the last N days.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public static function stats( $days = 30 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(abandoned_at IS NOT NULL) AS abandoned, SUM(status = 'recovered') AS recovered FROM %i WHERE created >= %s",
				self::table(),
				self::now( -$days * DAY_IN_SECONDS )
			),
			ARRAY_A
		) + array(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'revenue' => $wpdb->get_results( $wpdb->prepare( "SELECT currency, SUM(order_total) AS total FROM %i WHERE status = 'recovered' AND created >= %s GROUP BY currency", self::table(), self::now( -$days * DAY_IN_SECONDS ) ) ),
		);
	}
}
