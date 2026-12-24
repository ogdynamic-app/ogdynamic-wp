<?php
/**
 * Shared cart banner source catalog.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations;

class CartBannerSources {
	public const CORE_KEYS = array( 'site_name', 'site_tagline' );

	public static function catalog(): array {
		return array(
			array(
				'key'   => 'customer_first_name',
				'label' => __( 'Customer first name', 'ogdynamic' ),
				'group' => __( 'Customer', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'customer_last_name',
				'label' => __( 'Customer last name', 'ogdynamic' ),
				'group' => __( 'Customer', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'customer_full_name',
				'label' => __( 'Customer full name', 'ogdynamic' ),
				'group' => __( 'Customer', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'cart_total',
				'label' => __( 'Cart total', 'ogdynamic' ),
				'group' => __( 'Cart', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'cart_items_count',
				'label' => __( 'Cart items count', 'ogdynamic' ),
				'group' => __( 'Cart', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'product_title',
				'label' => __( 'First product title', 'ogdynamic' ),
				'group' => __( 'First product', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'product_price',
				'label' => __( 'First product price', 'ogdynamic' ),
				'group' => __( 'First product', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'product_image',
				'label' => __( 'First product image', 'ogdynamic' ),
				'group' => __( 'First product', 'ogdynamic' ),
				'type'  => 'image',
			),
			array(
				'key'   => 'product_sku',
				'label' => __( 'First product SKU', 'ogdynamic' ),
				'group' => __( 'First product', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'site_name',
				'label' => __( 'Site name', 'ogdynamic' ),
				'group' => __( 'Site', 'ogdynamic' ),
				'type'  => 'text',
			),
			array(
				'key'   => 'site_tagline',
				'label' => __( 'Site tagline', 'ogdynamic' ),
				'group' => __( 'Site', 'ogdynamic' ),
				'type'  => 'text',
			),
		);
	}

	public static function keys(): array {
		$keys = array();

		foreach ( self::catalog() as $source ) {
			$keys[] = $source['key'];
		}

		return $keys;
	}

	public static function core_resolve( string $key ): string {
		switch ( $key ) {
			case 'site_name':
				return get_bloginfo( 'name' );
			case 'site_tagline':
				return get_bloginfo( 'description' );
		}

		return '';
	}
}
