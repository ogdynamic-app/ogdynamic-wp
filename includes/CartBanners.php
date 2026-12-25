<?php
/**
 * Cart banner model.
 *
 * @package OGD
 */

namespace OGDynamic;

use OGDynamic\Integrations\CartBannerSources;
use OGDynamic\Integrations\IntegrationManager;
use OGDynamic\Integrations\SendContext;

class CartBanners {
	public const OPTION_PREFIX = 'cart_banner_';

	private static ?array $cache = null;

	public const DEFAULT_DISPLAY_WIDTH = 600;

	public const LINK_RECOVERY = 'recovery';
	public const LINK_NONE     = 'none';

	// SaaS image types (the `images` table's `type` column — the id is the
	// pointed-at row's own primary key, so `image_id` renders as-is).
	public const IMAGE_TYPE_CANVAS    = 1;
	public const IMAGE_TYPE_SLIDESHOW = 2;
	public const IMAGE_TYPE_RULE_SET  = 3;

	// CDN path segment per image type: /c/ canvas, /g/ slideshow GIF, /r/ rule set.
	protected const IMAGE_PATHS = array(
		self::IMAGE_TYPE_CANVAS    => 'c',
		self::IMAGE_TYPE_SLIDESHOW => 'g',
		self::IMAGE_TYPE_RULE_SET  => 'r',
	);

	public const RESERVED_ATTRS = array( 'id', 'width', 'alt', 'link', 'fallback', 'prefix', 'suffix', 'class' );

	public static function register_shortcode(): void {
		add_shortcode( 'ogdynamic_cart_banner', array( self::class, 'render_shortcode' ) );
	}

	public static function render_shortcode( $atts ): string {
		$atts = is_array( $atts ) ? $atts : array();

		$id = isset( $atts['id'] ) ? strtolower( sanitize_text_field( (string) $atts['id'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{12}$/', $id ) ) {
			return '';
		}

		$banner = self::get( $id );
		if ( null === $banner ) {
			return '';
		}

		$context = IntegrationManager::context();
		$params  = self::resolve_params( $banner, $context );
		$params  = self::apply_attr_overrides( $params, $atts );

		$link = isset( $atts['link'] ) ? (string) $atts['link'] : '';
		if ( '' === $link ) {
			$link = (string) ( $banner['link'] ?? self::LINK_RECOVERY );
		}
		$args = array(
			'alt'          => isset( $atts['alt'] ) && '' !== $atts['alt'] ? sanitize_text_field( (string) $atts['alt'] ) : $banner['name'],
			'link'         => ( self::LINK_RECOVERY === $link || self::LINK_NONE === $link ) ? $link : esc_url_raw( $link ),
			'width'        => isset( $atts['width'] ) ? absint( $atts['width'] ) : 0,
			'recovery_url' => $context->recovery_url(),
		);

		return self::image_markup( $banner, $params, $args );
	}

	public static function get_all(): array {
		if ( ! FeatureFlags::enabled( FeatureFlags::CART_BANNERS ) ) {
			return array();
		}

		if ( null === self::$cache ) {
			self::$cache = self::scan_all();
		}

		return self::$cache;
	}

	public static function scan_all(): array {
		global $wpdb;

		$prefix = Settings::PREFIX . self::OPTION_PREFIX;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC",
				$wpdb->esc_like( $prefix ) . '%'
			),
			ARRAY_A
		);

		$banners = array();

		foreach ( (array) $rows as $row ) {
			$banner = maybe_unserialize( $row['option_value'] );

			if ( is_array( $banner ) && ! empty( $banner['id'] ) ) {
				$banner = self::normalize( $banner );

				$banners[ (string) $banner['id'] ] = $banner;
			}
		}

		return $banners;
	}

	public static function get( string $id ): ?array {
		$id = strtolower( $id );

		if ( ! preg_match( '/^[a-f0-9]{12}$/', $id ) || ! FeatureFlags::enabled( FeatureFlags::CART_BANNERS ) ) {
			return null;
		}

		$banner = Settings::get( self::OPTION_PREFIX . $id );

		return is_array( $banner ) ? self::normalize( $banner ) : null;
	}

	/**
	 * Fill in the image fields a stored record is missing. Records saved
	 * before image-type support carry `canvas_id`/`canvas_name` only — a
	 * canvas is image type 1, and an image id *is* the canvas id, so those
	 * records are valid canvas banners as-is.
	 *
	 * @param array $banner Stored banner record.
	 * @return array Normalized record with `image_id`/`image_type` set.
	 */
	protected static function normalize( array $banner ): array {
		if ( ! isset( $banner['image_type'] ) ) {
			$banner['image_type'] = self::IMAGE_TYPE_CANVAS;
		}

		if ( '' === (string) ( $banner['image_id'] ?? '' ) && isset( $banner['canvas_id'] ) ) {
			$banner['image_id']   = (string) $banner['canvas_id'];
			$banner['image_name'] = (string) ( $banner['canvas_name'] ?? '' );
			unset( $banner['canvas_id'], $banner['canvas_name'] );
		}

		return $banner;
	}

	public static function save( array $banner ): array {
		$exists = ! empty( $banner['id'] ) && null !== self::get( (string) $banner['id'] );

		if ( ! $exists ) {
			$banner['id']         = self::new_id();
			$banner['created_at'] = current_time( 'mysql' );
		}

		$banner['updated_at'] = current_time( 'mysql' );

		self::claim_cartbounty_email( $banner );
		self::claim_wcap_channel( $banner );

		Settings::update( self::OPTION_PREFIX . $banner['id'], $banner );

		self::$cache = null;

		FeatureFlags::refresh_all();

		return $banner;
	}

	protected static function claim_cartbounty_email( array $banner ): void {
		$assignment = $banner['cartbounty'] ?? null;

		if ( ! is_array( $assignment ) || ! isset( $assignment['email'] ) ) {
			return;
		}

		$email = (int) $assignment['email'];

		foreach ( self::get_all() as $other_id => $other ) {
			if ( $other_id === (string) $banner['id'] ) {
				continue;
			}

			$other_assignment = $other['cartbounty'] ?? null;

			if ( is_array( $other_assignment ) && (int) ( $other_assignment['email'] ?? -1 ) === $email ) {
				unset( $other['cartbounty'] );
				Settings::update( self::OPTION_PREFIX . $other_id, $other );
			}
		}
	}

	protected static function claim_wcap_channel( array $banner ): void {
		if ( empty( $banner['wcap'] ) ) {
			return;
		}

		foreach ( self::get_all() as $other_id => $other ) {
			if ( $other_id === (string) $banner['id'] ) {
				continue;
			}

			if ( ! empty( $other['wcap'] ) ) {
				unset( $other['wcap'] );
				Settings::update( self::OPTION_PREFIX . $other_id, $other );
			}
		}
	}

	public static function delete( string $id ): bool {
		if ( null === self::get( $id ) ) {
			return false;
		}

		Settings::delete( self::OPTION_PREFIX . strtolower( $id ) );

		self::$cache = null;

		FeatureFlags::refresh_all();

		return true;
	}

	public static function new_id(): string {
		do {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeded_random_bytes -- random_bytes is CSPRNG, not seedable mt_rand.
			$id = bin2hex( random_bytes( 6 ) );
		} while ( null !== self::get( $id ) );

		return $id;
	}

	public static function resolve_params( array $banner, ?SendContext $context = null ): array {
		$map  = (array) ( $banner['map'] ?? array() );
		$keys = array();

		foreach ( $map as $entry ) {
			$attr_key = (string) ( $entry['attr_key'] ?? '' );
			$key      = (string) ( $entry['key'] ?? '' );

			if ( '' !== $attr_key && '' !== $key && 'custom' !== $key ) {
				$keys[] = $key;
			}
		}

		$resolved = IntegrationManager::resolve_sources( array_unique( $keys ), $context );

		$params = array();

		foreach ( $map as $entry ) {
			$attr_key = (string) ( $entry['attr_key'] ?? '' );
			$key      = (string) ( $entry['key'] ?? '' );

			if ( '' === $attr_key ) {
				continue;
			}

			if ( 'custom' === $key ) {
				$params[ $attr_key ] = (string) ( $entry['value'] ?? '' );
				continue;
			}

			if ( '' !== $key ) {
				$params[ $attr_key ] = $resolved[ $key ] ?? '';
			}
		}

		return $params;
	}

	public static function apply_attr_overrides( array $params, array $atts ): array {
		foreach ( $atts as $att_key => $att_value ) {
			if ( is_int( $att_key ) || ! is_string( $att_value ) ) {
				continue;
			}

			if ( in_array( $att_key, self::RESERVED_ATTRS, true ) ) {
				continue;
			}

			if ( ! preg_match( '/^[A-Za-z0-9_.\-]{1,64}$/', $att_key ) ) {
				continue;
			}

			if ( '' !== $att_value ) {
				$params[ $att_key ] = $att_value;
			}
		}

		return $params;
	}

	public static function banner_url( array $banner, array $params ): string {
		// Canvas, slideshow GIF, or rule set — same flat params, one path
		// segment per type.
		$type = (int) ( $banner['image_type'] ?? self::IMAGE_TYPE_CANVAS );

		// A canvas variant is a design inside the base canvas: it rides on
		// the base's `/c/` URL as `?_variant={slug}` (no selector = the
		// base's own design).
		$variant_slug = (string) ( $banner['variant_slug'] ?? '' );
		if ( self::IMAGE_TYPE_CANVAS === $type && '' !== $variant_slug ) {
			$params['_variant'] = $variant_slug;
		}

		$filtered = apply_filters( 'ogdynamic_email_banner_params', $params, $banner );

		if ( is_array( $filtered ) ) {
			$params = $filtered;
		}

		$params = self::filter_params( $params );

		$path = self::IMAGE_PATHS[ $type ] ?? self::IMAGE_PATHS[ self::IMAGE_TYPE_CANVAS ];

		$url = untrailingslashit( OGDYNAMIC_CDN ) . '/' . $path . '/' . rawurlencode( (string) ( $banner['image_id'] ?? '' ) );

		if ( array() !== $params ) {
			$url .= '?' . http_build_query( self::decode_entities( $params ) );
		}

		return $url;
	}

	public static function image_markup( array $banner, array $params, array $args = array() ): string {
		$url = self::banner_url( $banner, $params );

		$width = (int) ( $args['width'] ?? 0 );
		if ( $width <= 0 ) {
			$width = (int) ( $banner['display_width'] ?? self::DEFAULT_DISPLAY_WIDTH );
		}
		if ( $width <= 0 ) {
			$width = self::DEFAULT_DISPLAY_WIDTH;
		}

		$alt = (string) ( $args['alt'] ?? '' );
		if ( '' === $alt ) {
			$alt = (string) ( $banner['name'] ?? __( 'Banner', 'ogdynamic' ) );
		}

		$margin_top    = max( 0, min( 200, (int) ( $args['margin_top'] ?? 0 ) ) );
		$margin_bottom = max( 0, min( 200, (int) ( $args['margin_bottom'] ?? 0 ) ) );

		$border_radius = array_key_exists( 'border_radius', $args )
			? max( 0, min( 40, (int) $args['border_radius'] ) )
			: max( 0, min( 40, (int) ( $banner['border_radius'] ?? 0 ) ) );

		$styles = array(
			'width'           => '100%',
			'max-width'       => $width . 'px',
			'height'          => 'auto',
			'display'         => 'block',
			'margin-top'      => $margin_top . 'px',
			'margin-right'    => 'auto',
			'margin-bottom'   => $margin_bottom . 'px',
			'margin-left'     => 'auto',
			'border-radius'   => $border_radius > 0 ? $border_radius . 'px' : null,
			'border'          => '0',
			'outline'         => 'none',
			'text-decoration' => 'none',
		);

		$img = sprintf(
			'<img src="%s" alt="%s" width="%d" style="%s" />',
			esc_url( $url ),
			esc_attr( $alt ),
			$width,
			esc_attr( self::style_attribute( $styles ) )
		);

		$link = trim( (string) ( $args['link'] ?? '' ) );

		if ( self::LINK_RECOVERY === $link ) {
			$link = isset( $args['recovery_url'] ) && is_string( $args['recovery_url'] )
				? trim( $args['recovery_url'] )
				: self::recovery_url();
		} elseif ( self::LINK_NONE === $link || ( '' !== $link && ! wp_http_validate_url( $link ) ) ) {
			$link = '';
		}

		if ( '' !== $link ) {
			$img = sprintf(
				'<a href="%s" target="_blank" style="text-decoration:none;">%s</a>',
				esc_url( $link ),
				$img
			);
		}

		$filtered = apply_filters( 'ogdynamic_email_banner_markup', $img, $banner, $params, $args );

		return is_string( $filtered ) ? $filtered : $img;
	}

	public static function recovery_url(): string {
		return IntegrationManager::recovery_url();
	}

	protected static function filter_params( array $params ): array {
		$filtered = array();

		foreach ( $params as $key => $value ) {
			if ( is_string( $value ) ) {
				$value = trim( $value );
			}

			if ( is_numeric( $value ) && ! is_string( $value ) ) {
				$value = (string) $value;
			}

			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}

			if ( ! preg_match( '/^[A-Za-z0-9_.\-]{1,64}$/', $key ) ) {
				continue;
			}

			if ( strlen( $value ) > 2000 ) {
				$value = substr( $value, 0, 2000 );
			}

			$filtered[ $key ] = $value;
		}

		ksort( $filtered );

		return $filtered;
	}

	protected static function style_attribute( array $styles ): string {
		$parts = array();

		foreach ( $styles as $property => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}

			$parts[] = $property . ': ' . $value;
		}

		return implode( '; ', $parts );
	}

	protected static function decode_entities( $value ) {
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
