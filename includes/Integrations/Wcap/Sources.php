<?php
/**
 * Abandoned Cart Lite (Tyche) send context.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations\Wcap;

use OGDynamic\Integrations\SendContext;

class Sources {
	/**
	 * The abandoned-cart row of the email Tyche is building.
	 *
	 * @var object|null
	 */
	protected static ?object $cart = null;

	/**
	 * Lowercased address Tyche sends the captured email to.
	 *
	 * @var string
	 */
	protected static string $recipient = '';

	protected static string $recovery_url = '';

	protected static array $items = array();

	protected static array $total_items = array();

	protected static bool $table_renders = false;

	/**
	 * Capture the email Tyche is building.
	 *
	 * Its cron fires `wcal_abandoned_cart_email_content_cart.link` for every
	 * reminder email — before the body is finished and handed to wp_mail() —
	 * with the finished recovery track URL (it embeds Tyche's sent-history id
	 * and HMAC, so it cannot be rebuilt) and the cart row, whose `user_email`
	 * is the very address the email is sent to.
	 *
	 * @param mixed $url     Value Tyche passes through the filter.
	 * @param mixed $preview Tyche's own preview flag (always false here).
	 * @param mixed $cart    Abandoned-cart row.
	 * @return mixed The value, unchanged.
	 */
	public static function capture( $url, $preview = false, $cart = null ) {
		self::clear();

		$recipient = is_object( $cart ) && isset( $cart->user_email ) ? self::normalize_email( (string) $cart->user_email ) : '';

		if ( ! is_object( $cart ) || ! isset( $cart->id ) || '' === $recipient || ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		self::$cart         = $cart;
		self::$recipient    = $recipient;
		self::$recovery_url = $url;

		self::prepare();

		return $url;
	}

	/** Whether an email is captured and waiting to go out. */
	public static function pending(): bool {
		return null !== self::$cart;
	}

	public static function recipient(): string {
		return self::$recipient;
	}

	/**
	 * Whether Tyche prints its cart table for the captured cart. It replaces
	 * the whole table with a "product no longer exists" notice when the last
	 * line's product lookup fails.
	 */
	public static function renders_table(): bool {
		return self::$table_renders;
	}

	public static function clear(): void {
		self::$cart          = null;
		self::$recipient     = '';
		self::$recovery_url  = '';
		self::$items         = array();
		self::$total_items   = array();
		self::$table_renders = false;
	}

	public static function context(): SendContext {
		$cart = self::$cart;

		if ( null === $cart ) {
			return SendContext::from_array( array() );
		}

		list( $first_name, $last_name ) = self::customer_names( $cart );

		$items = self::$items;
		$first = self::product( $items[0] ?? null );
		$mode  = self::tax_mode();
		$count = 0;

		foreach ( $items as $item ) {
			$count += (int) $item['quantity'];
		}

		return SendContext::from_array(
			array(
				'customer_first_name' => $first_name,
				'customer_last_name'  => $last_name,
				'cart_total'          => self::cart_total( $mode ),
				'cart_currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : null,
				'cart_items_count'    => $count > 0 ? $count : null,
				'first_product_title' => $first['title'] ?? null,
				'first_product_price' => isset( $items[0] ) ? self::unit_price( $items[0], $mode ) : null,
				'first_product_image' => $first['image'] ?? null,
				'first_product_sku'   => $first['sku'] ?? null,
				'recovery_url'        => self::$recovery_url,
			)
		);
	}

	/** Split the cart's lines the way Tyche's table does — once, at capture. */
	protected static function prepare(): void {
		$cart = self::$cart;

		if ( null === $cart ) {
			return;
		}

		$existing    = array();
		$total_items = array();
		$last_exists = false;

		foreach ( self::items( $cart ) as $item ) {
			if ( self::product_exists( $item ) ) {
				$existing[]    = $item;
				$total_items[] = $item;
				$last_exists   = true;
				continue;
			}

			// Tyche resets its total at each missing product.
			$total_items = array();
			$last_exists = false;
		}

		self::$items         = $existing;
		self::$total_items   = $total_items;
		self::$table_renders = $last_exists;
	}

	protected static function normalize_email( string $email ): string {
		return strtolower( trim( $email ) );
	}

	protected static function customer_names( object $cart ): array {
		$user_id = isset( $cart->user_id ) ? (int) $cart->user_id : 0;

		if ( isset( $cart->user_type ) && 'GUEST' === $cart->user_type ) {
			if ( $user_id < 1 ) {
				return array( null, null );
			}

			global $wpdb;

			$table = $wpdb->prefix . 'ac_guest_abandoned_cart_history_lite';

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix + fixed suffix, not user input
			$sql = $wpdb->prepare( "SELECT billing_first_name, billing_last_name FROM {$table} WHERE id = %d", $user_id );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- single-row lookup per email render
			$guest = $wpdb->get_row( $sql );

			if ( null === $guest ) {
				return array( null, null );
			}

			return array(
				'' !== (string) $guest->billing_first_name ? (string) $guest->billing_first_name : null,
				'' !== (string) $guest->billing_last_name ? (string) $guest->billing_last_name : null,
			);
		}

		if ( $user_id < 1 ) {
			return array( null, null );
		}

		$first = get_user_meta( $user_id, 'billing_first_name', true );
		$last  = get_user_meta( $user_id, 'billing_last_name', true );
		$user  = null;

		if ( '' === $first || '' === $last ) {
			$user = get_userdata( $user_id );
		}

		$first = '' !== $first ? $first : (string) ( $user->first_name ?? '' );
		$last  = '' !== $last ? $last : (string) ( $user->last_name ?? '' );

		return array(
			'' !== $first ? $first : null,
			'' !== $last ? $last : null,
		);
	}

	protected static function items( object $cart ): array {
		if ( empty( $cart->abandoned_cart_info ) ) {
			return array();
		}

		$info = json_decode( (string) $cart->abandoned_cart_info );

		if ( ! isset( $info->cart ) || ! is_object( $info->cart ) ) {
			return array();
		}

		$items = array();

		foreach ( get_object_vars( $info->cart ) as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}

			$items[] = array(
				'product_id'        => (int) ( $item->product_id ?? 0 ),
				'variation_id'      => (int) ( $item->variation_id ?? 0 ),
				'quantity'          => (int) ( $item->quantity ?? 0 ),
				'line_total'        => (float) ( $item->line_total ?? 0 ),
				'line_subtotal'     => (float) ( $item->line_subtotal ?? 0 ),
				'line_tax'          => (float) ( $item->line_tax ?? 0 ),
				'line_subtotal_tax' => (float) ( $item->line_subtotal_tax ?? 0 ),
			);
		}

		return $items;
	}

	protected static function product_exists( array $item ): bool {
		return function_exists( 'wc_get_product' ) && wc_get_product( $item['product_id'] ) instanceof \WC_Product;
	}

	protected static function cart_total( array $mode ): float {
		$total = 0.0;
		$tax   = 0.0;

		foreach ( self::$total_items as $item ) {
			$total += self::line_amount( $item, $mode['tested_tax'] );
			$tax   += (float) $item['line_tax'];
		}

		if ( $mode['tax_row'] ) {
			$total += $tax;
		}

		return $total;
	}

	protected static function unit_price( array $item, array $mode ): ?float {
		$quantity = (int) $item['quantity'];

		if ( $quantity < 1 ) {
			return null;
		}

		return self::line_amount( $item, $mode['tested_tax'] ) / $quantity;
	}

	protected static function line_amount( array $item, string $tested_tax ): float {
		$line_total    = (float) $item['line_total'];
		$line_subtotal = (float) $item['line_subtotal'];

		if ( '' === $tested_tax ) {
			return $line_total;
		}

		return (float) $item[ $tested_tax ] > 0
			? $line_subtotal + (float) $item['line_subtotal_tax']
			: $line_total;
	}

	protected static function tax_mode(): array {
		$prices_include_tax = (string) get_option( 'woocommerce_prices_include_tax', '' );
		$taxed              = 'yes' === get_option( 'woocommerce_calc_taxes', '' );

		if ( 'no' === $prices_include_tax && $taxed ) {
			return array(
				'tested_tax' => '',
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Tyche's own filter, applied under its name
				'tax_row'    => (bool) apply_filters( 'wcal_show_taxes', true ),
			);
		}

		return array(
			'tested_tax' => ( 'yes' === $prices_include_tax && $taxed ) ? 'line_tax' : 'line_subtotal_tax',
			'tax_row'    => false,
		);
	}

	protected static function product( ?array $item ): array {
		if ( null === $item || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$product = null;

		foreach ( array_filter( array_unique( array( $item['variation_id'], $item['product_id'] ) ) ) as $id ) {
			$candidate = wc_get_product( (int) $id );

			if ( $candidate instanceof \WC_Product ) {
				$product = $candidate;
				break;
			}
		}

		if ( null === $product ) {
			return array();
		}

		$image = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'large' ) : '';

		if ( '' === $image && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );

			if ( $parent instanceof \WC_Product && $parent->get_image_id() ) {
				$image = wp_get_attachment_image_url( $parent->get_image_id(), 'large' );
			}
		}

		$sku = $product->get_sku();

		return array(
			'title' => $product->get_name(),
			'image' => '' !== $image ? $image : null,
			'sku'   => '' !== $sku ? $sku : null,
		);
	}
}
