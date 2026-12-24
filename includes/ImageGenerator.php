<?php
/**
 * Dynamic image URL generation.
 *
 * @package OGD
 */

namespace OGDynamic;

use WP_Post;
use WP_Term;
use WP_User;

class ImageGenerator {
	public const OG_IMAGE_WIDTH  = 1200;
	public const OG_IMAGE_HEIGHT = 630;

	public const TWITTER_IMAGE_WIDTH  = 1200;
	public const TWITTER_IMAGE_HEIGHT = 600;

	protected static ?array $query              = null;
	protected static ?bool $has_generated_image = null;

	protected static ?string $template_id = null;

	protected static ?int $image_width  = null;
	protected static ?int $image_height = null;

	protected static array $product_memo = array();

	public static function get_template_key(): ?string {
		if ( is_category() ) {
			$key = 'category';
		} elseif ( is_tag() ) {
			$key = 'tag';
		} elseif ( is_author() ) {
			$key = 'author';
		} elseif ( is_date() ) {
			$key = 'date';
		} elseif ( is_search() ) {
			$key = 'search';
		} elseif ( is_front_page() ) {
			$key = 'home';
		} elseif ( is_home() ) {
			$key = 'blog';
		} elseif ( is_singular( 'product' ) ) {
			$key = 'product';
		} elseif ( is_singular( 'post' ) ) {
			$key = 'post';
		} elseif ( is_singular( 'page' ) ) {
			$key = 'page';
		} else {
			$key = null;
		}

		$key = apply_filters( 'ogdynamic_template_key', $key );

		return is_string( $key ) && '' !== $key ? sanitize_key( $key ) : null;
	}

	public static function has_generated_image(): bool {
		if ( null !== self::$has_generated_image ) {
			return self::$has_generated_image;
		}

		$attrs = self::get_attrs();

		if ( null === $attrs ) {
			self::$has_generated_image = false;
		} else {
			self::$query               = $attrs;
			self::$has_generated_image = true;
		}

		return self::$has_generated_image;
	}

	protected static function get_template_url(): string {
		return OGDYNAMIC_CDN . 'c/' . self::$template_id;
	}

	public static function get_image_url(): string {
		$url = self::get_template_url();

		if ( empty( self::$query ) ) {
			return $url;
		}

		return $url . '?' . self::build_query( self::$query );
	}

	public static function get_twitter_image_url(): string {
		if ( self::has_twitter_sized_image() ) {
			return self::get_image_url();
		}

		$query = is_array( self::$query ) ? self::$query : array();

		$query['intent'] = 'twitter';

		return self::get_template_url() . '?' . self::build_query( $query );
	}

	public static function get_attrs(): ?array {
		$mapping = self::get_current_mapping();

		if ( null === $mapping ) {
			return null;
		}

		return self::get_mapping_attrs( $mapping['key'], $mapping['mapping'] );
	}

	private static function get_current_mapping(): ?array {
		$key = self::get_template_key();

		if ( null === $key ) {
			$key = 'default';
		}

		return self::get_mapping_for_key( $key );
	}

	private static function get_mapping_for_key( string $key ): ?array {
		$mapping = Template::get_mapping( $key );

		if ( empty( $mapping ) && 'default' !== $key && FeatureFlags::enabled( FeatureFlags::OG_DEFAULT ) ) {
			$mapping = Template::get_mapping( 'default' );
		}

		if ( empty( $mapping ) ) {
			return null;
		}

		self::$template_id  = (string) $mapping['template_id'];
		self::$image_width  = self::mapping_dimension( $mapping, 'width' );
		self::$image_height = self::mapping_dimension( $mapping, 'height' );

		return array(
			'key'     => $key,
			'mapping' => $mapping,
		);
	}

	public static function get_image_width(): int {
		return self::$image_width ?? self::OG_IMAGE_WIDTH;
	}

	public static function get_image_height(): int {
		return self::$image_height ?? self::OG_IMAGE_HEIGHT;
	}

	public static function has_standard_og_image(): bool {
		return self::OG_IMAGE_WIDTH === self::get_image_width()
			&& self::OG_IMAGE_HEIGHT === self::get_image_height();
	}

	public static function has_twitter_sized_image(): bool {
		return self::TWITTER_IMAGE_WIDTH === self::get_image_width()
			&& self::TWITTER_IMAGE_HEIGHT === self::get_image_height();
	}

	public static function has_twitter_image(): bool {
		return self::has_standard_og_image() || self::has_twitter_sized_image();
	}

	private static function mapping_dimension( array $mapping, string $key ): ?int {
		if ( ! isset( $mapping[ $key ] ) || ! is_numeric( $mapping[ $key ] ) ) {
			return null;
		}

		$value = (int) $mapping[ $key ];

		return $value >= 1 && $value <= 10000 ? $value : null;
	}

	private static function get_mapping_attrs( string $key, array $mapping ): array {
		$method = 'get_' . $key . '_data';
		if ( ! method_exists( self::class, $method ) ) {
			return array();
		}

		return self::$method( $mapping );
	}

	private static function get_default_data( array $mapping ): array {
		return self::resolve_archive_mapping( $mapping );
	}

	private static function get_post_data( array $mapping ): array {
		$post = get_post();
		if ( ! $post ) {
			return array();
		}
		return self::resolve_mapping( $post, $mapping );
	}

	private static function get_page_data( array $mapping ): array {
		$post = get_post();
		if ( ! $post ) {
			return array();
		}
		return self::resolve_mapping( $post, $mapping );
	}

	private static function get_home_data( array $mapping ): array {
		return self::resolve_archive_mapping( $mapping );
	}

	private static function get_blog_data( array $mapping ): array {
		return self::resolve_archive_mapping( $mapping );
	}

	private static function get_category_data( array $mapping ): array {
		$term = get_queried_object();
		if ( ! $term ) {
			return array();
		}
		return self::resolve_mapping( $term, $mapping );
	}

	private static function get_tag_data( array $mapping ): array {
		$term = get_queried_object();
		if ( ! $term ) {
			return array();
		}
		return self::resolve_mapping( $term, $mapping );
	}

	private static function get_author_data( array $mapping ): array {
		$term = get_queried_object();
		if ( ! $term ) {
			return array();
		}
		return self::resolve_mapping( $term, $mapping );
	}

	private static function get_date_data( array $mapping ): array {
		return self::resolve_archive_mapping( $mapping );
	}

	private static function get_search_data( array $mapping ): array {
		return self::resolve_archive_mapping( $mapping );
	}

	private static function get_product_data( array $mapping ): array {
		$post = get_post();
		if ( ! $post ) {
			return array();
		}
		return self::resolve_mapping( $post, $mapping );
	}

	private static function resolve_mapping( $source_object, array $mapping ): array {
		$params = array();
		foreach ( $mapping['map'] ?? array() as $item ) {
			$attr_key = (string) ( $item['attr_key'] ?? '' );
			$key      = (string) ( $item['key'] ?? '' );
			if ( '' === $attr_key || '' === $key ) {
				continue;
			}
			$params[ $attr_key ] = self::resolve_field_value( $source_object, $key );
		}
		return self::filter_params( $params );
	}

	private static function resolve_archive_mapping( array $mapping ): array {
		$params = array();
		foreach ( $mapping['map'] ?? array() as $item ) {
			$attr_key = (string) ( $item['attr_key'] ?? '' );
			$key      = (string) ( $item['key'] ?? '' );
			if ( '' === $attr_key || '' === $key ) {
				continue;
			}
			$params[ $attr_key ] = self::resolve_archive_field( $key );
		}
		return self::filter_params( $params );
	}

	private static function resolve_field_value( $source_object, string $source ) {
		if ( $source_object instanceof WP_Post ) {
			return self::resolve_post_field( $source_object, $source );
		}
		if ( $source_object instanceof WP_Term ) {
			return self::resolve_term_field( $source_object, $source );
		}
		if ( $source_object instanceof WP_User ) {
			return self::resolve_user_field( $source_object, $source );
		}
		return '';
	}

	private static function resolve_post_field( WP_Post $post, string $source ) {
		$value = '';
		switch ( $source ) {
			case 'post_title':
				$value = get_the_title( $post );
				break;
			case 'excerpt':
				$value = has_excerpt( $post )
					? wp_strip_all_tags( $post->post_excerpt )
					: wp_trim_words( wp_strip_all_tags( $post->post_content ), 55 );
				break;
			case 'trimmed_content':
				$value = wp_trim_words( wp_strip_all_tags( $post->post_content ), 24 );
				break;
			case 'featured_image':
				$image_url = get_the_post_thumbnail_url( $post, 'full' );
				$value     = false !== $image_url ? $image_url : '';
				break;
			case 'author_name':
				$value = get_the_author_meta( 'display_name', (int) $post->post_author );
				break;
			case 'published_date':
				$value = get_the_date( '', $post );
				break;
			case 'modified_date':
				$value = get_the_modified_date( '', $post );
				break;
			case 'category':
				$value = implode( ', ', self::term_names( $post->ID, 'category' ) );
				break;
			case 'tags':
				$value = self::term_names( $post->ID, 'post_tag' );
				break;
			case 'site_name':
				$value = get_bloginfo( 'name' );
				break;
			case 'site_tagline':
				$value = get_bloginfo( 'description' );
				break;
			case 'product_short_description':
				$value = self::product_value( $post, 'short_description' );
				break;
			case 'product_price':
				$value = self::product_value( $post, 'price' );
				break;
			case 'regular_price':
				$value = self::product_value( $post, 'regular_price' );
				break;
			case 'sale_price':
				$value = self::product_value( $post, 'sale_price' );
				break;
			case 'currency':
				$value = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '';
				break;
			case 'sku':
				$value = self::product_value( $post, 'sku' );
				break;
			case 'product_category':
				$value = implode( ', ', self::term_names( $post->ID, 'product_cat' ) );
				break;
			case 'product_tags':
				$value = self::term_names( $post->ID, 'product_tag' );
				break;
			case 'product_attributes':
				$value = self::product_attributes( $post );
				break;
			case 'stock_status':
				$value = self::product_value( $post, 'stock_status' );
				break;
			case 'rating':
				$value = self::product_value( $post, 'rating' );
				break;
			case 'review_count':
				$value = self::product_value( $post, 'review_count' );
				break;
			default:
				$value = self::acf_field_value( $post, $source );
		}
		return $value;
	}

	private static function acf_field_value( WP_Post $post, string $source ): string {
		if ( 0 !== strpos( $source, 'acf_' ) || ! function_exists( 'get_field_object' ) ) {
			return '';
		}

		$field = get_field_object( substr( $source, 4 ), $post->ID );

		if ( ! is_array( $field ) ) {
			return '';
		}

		return self::format_acf_value( (string) ( $field['type'] ?? '' ), $field['value'] ?? null );
	}

	private static function format_acf_value( string $type, $value ): string {
		if ( null === $value || '' === $value || false === $value || array() === $value ) {
			return '';
		}

		if ( ! is_array( $value ) ) {
			if ( 'image' === $type || 'file' === $type ) {
				return self::acf_attachment_url( $value );
			}

			return trim( wp_strip_all_tags( (string) $value ) );
		}

		if ( 'image' === $type || 'file' === $type ) {
			return self::acf_attachment_url( $value );
		}

		if ( 'gallery' === $type ) {
			foreach ( $value as $item ) {
				$url = self::acf_attachment_url( $item );
				if ( '' !== $url ) {
					return $url;
				}
			}
			return '';
		}

		if ( 'link' === $type ) {
			$url = $value['url'] ?? '';
			return is_string( $url ) ? $url : '';
		}

		$parts = array();
		foreach ( $value as $item ) {
			if ( $item instanceof WP_Post ) {
				$parts[] = get_the_title( $item );
			} elseif ( $item instanceof WP_Term ) {
				$parts[] = $item->name;
			} elseif ( is_scalar( $item ) ) {
				$parts[] = (string) $item;
			}
		}

		return implode( ', ', $parts );
	}

	private static function acf_attachment_url( $item ): string {
		if ( is_numeric( $item ) ) {
			$url = wp_get_attachment_url( (int) $item );

			return is_string( $url ) ? $url : '';
		}

		if ( is_array( $item ) && isset( $item['url'] ) && is_string( $item['url'] ) ) {
			return $item['url'];
		}

		return is_string( $item ) ? $item : '';
	}

	private static function resolve_term_field( WP_Term $term, string $source ): string {
		$value = '';
		switch ( $source ) {
			case 'category':
			case 'tag':
				$value = $term->name;
				break;
			case 'site_name':
				$value = get_bloginfo( 'name' );
				break;
			case 'site_tagline':
				$value = get_bloginfo( 'description' );
				break;
		}
		return (string) $value;
	}

	private static function resolve_user_field( WP_User $user, string $source ): string {
		$value = '';
		switch ( $source ) {
			case 'author_name':
				$value = $user->display_name;
				break;
			case 'site_name':
				$value = get_bloginfo( 'name' );
				break;
			case 'site_tagline':
				$value = get_bloginfo( 'description' );
				break;
		}
		return (string) $value;
	}

	private static function resolve_archive_field( string $source ): string {
		$value = '';
		switch ( $source ) {
			case 'site_name':
				$value = get_bloginfo( 'name' );
				break;
			case 'site_tagline':
				$value = get_bloginfo( 'description' );
				break;
		}
		return (string) $value;
	}

	protected static function product( int $post_id ) {
		if ( ! array_key_exists( $post_id, self::$product_memo ) ) {
			self::$product_memo[ $post_id ] = function_exists( 'wc_get_product' )
				? wc_get_product( $post_id )
				: false;
		}

		return self::$product_memo[ $post_id ];
	}

	private static function product_value( WP_Post $post, string $field ): string {
		$product = self::product( $post->ID );
		if ( ! $product ) {
			return '';
		}
		switch ( $field ) {
			case 'short_description':
				return wp_strip_all_tags( $product->get_short_description() );
			case 'price':
				return self::format_product_price( $product->get_price() );
			case 'regular_price':
				return self::format_product_price( $product->get_regular_price() );
			case 'sale_price':
				return self::format_product_price( $product->get_sale_price() );
			case 'sku':
				return $product->get_sku();
			case 'stock_status':
				return $product->get_stock_status();
			case 'rating':
				return (string) $product->get_average_rating();
			case 'review_count':
				return (string) $product->get_review_count();
		}
		return '';
	}

	private static function format_product_price( string $price ): string {
		if ( '' === $price ) {
			return '';
		}

		if ( ! function_exists( 'wc_price' ) ) {
			return $price;
		}

		$charset = get_bloginfo( 'charset' );
		if ( '' === $charset ) {
			$charset = 'UTF-8';
		}

		return html_entity_decode(
			wp_strip_all_tags( wc_price( $price ) ),
			ENT_QUOTES,
			$charset
		);
	}

	private static function product_attributes( WP_Post $post ): array {
		$product = self::product( $post->ID );
		if ( ! $product ) {
			return array();
		}

		$attributes = array();
		foreach ( $product->get_attributes() as $attribute ) {
			$name  = $attribute->get_name();
			$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name, $product ) : $name;
			$value = self::product_attribute_value( $product->get_id(), $attribute );

			if ( '' === $value ) {
				continue;
			}

			$attributes[] = array(
				'label' => $label,
				'value' => $value,
			);
		}

		return $attributes;
	}

	private static function product_attribute_value( int $product_id, $attribute ): string {
		if ( $attribute->is_taxonomy() && function_exists( 'wc_get_product_terms' ) ) {
			$terms = wc_get_product_terms( $product_id, $attribute->get_name(), array( 'fields' => 'names' ) );
			if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
				return '';
			}

			return implode( ', ', $terms );
		}

		return implode(
			', ',
			array_map(
				'wc_clean',
				array_map( 'strval', $attribute->get_options() )
			)
		);
	}

	private static function term_names( int $post_id, string $taxonomy ): array {
		$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		return array_values( array_map( 'strval', $terms ) );
	}

	private static function filter_params( array $params ): array {
		return array_filter(
			$params,
			static function ( $value ): bool {
				if ( is_array( $value ) ) {
					return array() !== $value;
				}

				return '' !== trim( (string) $value );
			}
		);
	}

	private static function build_query( array $query ): string {
		return http_build_query( self::decode_entities( $query ) );
	}

	private static function decode_entities( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( self::class, 'decode_entities' ), $value );
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		$charset = get_bloginfo( 'charset' );
		if ( '' === $charset ) {
			$charset = 'UTF-8';
		}

		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, $charset );
	}
}
