<?php
/**
 * CartBounty send context builder.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations\CartBounty;

use OGDynamic\Integrations\SendContext;

class Sources {
	protected static ?object $cart = null;

	protected static ?int $step = null;

	public static function capture( string $url, int $step_nr = 0 ): string {
		self::$cart = null;
		self::$step = null;

		if ( ! preg_match( '/cartbounty=[^&]*-(\d+)/', $url, $matches ) ) {
			return $url;
		}

		$cart_id = (int) $matches[1];
		if ( $cart_id < 1 || ! defined( 'CARTBOUNTY_TABLE_NAME' ) ) {
			return $url;
		}

		global $wpdb;

		$table = $wpdb->prefix . CARTBOUNTY_TABLE_NAME;

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix + plugin constant, not user input
			"SELECT id, name, surname, email, cart_contents, cart_total, currency, session_id FROM {$table} WHERE id = %d",
			$cart_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- single-row lookup per email render
		$cart = $wpdb->get_row( $sql );

		if ( null !== $cart && ! empty( $cart->email ) ) {
			self::$cart = $cart;
			self::$step = $step_nr;
		}

		return $url;
	}

	public static function current_step(): ?int {
		return self::$step;
	}

	public static function set_preview_step( int $step ): void {
		if ( null === self::$step ) {
			self::$step = $step;
		}
	}

	public static function clear(): void {
		self::$cart = null;
		self::$step = null;
	}

	public static function context(): SendContext {
		$cart = self::$cart;

		if ( null === $cart ) {
			return SendContext::from_array( array() );
		}

		$products = self::products( $cart );
		$first    = array();

		foreach ( $products as $product ) {
			if ( is_array( $product ) && ! empty( $product['product_title'] ) ) {
				$first = $product;
				break;
			}
		}

		$count = 0;
		foreach ( $products as $product ) {
			if ( is_array( $product ) ) {
				$count += (int) ( $product['quantity'] ?? 0 );
			}
		}

		return SendContext::from_array(
			array(
				'customer_first_name' => isset( $cart->name ) ? $cart->name : null,
				'customer_last_name'  => isset( $cart->surname ) ? $cart->surname : null,
				'cart_total'          => isset( $cart->cart_total ) ? (float) $cart->cart_total : null,
				'cart_currency'       => isset( $cart->currency ) ? $cart->currency : null,
				'cart_items_count'    => $count > 0 ? $count : null,
				'first_product_title' => $first['product_title'] ?? null,
				'first_product_price' => self::product_price( $first ),
				'first_product_image' => self::product_image( $first ),
				'first_product_sku'   => self::product_sku( $first ),
				'recovery_url'        => self::recovery_url( $cart ),
			)
		);
	}

	protected static function recovery_url( object $cart ): ?string {
		if ( ! defined( 'CARTBOUNTY_ENCRYPTION_KEY' ) || ! function_exists( 'wc_get_cart_url' ) ) {
			return null;
		}

		$hash = hash_hmac( 'sha256', $cart->email . $cart->session_id, CARTBOUNTY_ENCRYPTION_KEY ) . '-' . $cart->id;

		return wc_get_cart_url() . '?cartbounty=' . $hash;
	}

	protected static function products( object $cart ): array {
		if ( empty( $cart->cart_contents ) ) {
			return array();
		}

		$contents = maybe_unserialize( $cart->cart_contents );

		if ( is_array( $contents ) && isset( $contents['products'] ) ) {
			$contents = $contents['products'];
		}

		return is_array( $contents ) ? $contents : array();
	}

	protected static function product_price( array $product ): ?float {
		if ( empty( $product['product_variation_price'] ) ) {
			return null;
		}

		return (float) $product['product_variation_price'];
	}

	protected static function product_image( array $product ): ?string {
		if ( empty( $product['product_id'] ) ) {
			return null;
		}

		if ( ! empty( $product['product_variation_id'] ) ) {
			$image = get_the_post_thumbnail_url( (int) $product['product_variation_id'], 'large' );

			if ( ! empty( $image ) ) {
				return $image;
			}
		}

		$image = get_the_post_thumbnail_url( (int) $product['product_id'], 'large' );

		return ! empty( $image ) ? $image : null;
	}

	protected static function product_sku( array $product ): ?string {
		if ( empty( $product['product_id'] ) || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product_object = wc_get_product( (int) $product['product_id'] );

		if ( ! $product_object instanceof \WC_Product ) {
			return null;
		}

		$sku = $product_object->get_sku();

		return '' !== $sku ? $sku : null;
	}
}
