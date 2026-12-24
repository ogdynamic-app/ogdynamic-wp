<?php
/**
 * Abandoned Cart Lite (Tyche) integration.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations;

use OGDynamic\CartBanners;
use OGDynamic\FeatureFlags;
use OGDynamic\Integrations\Wcap\Sources;

class WcapIntegration implements Integration {

	public const PLACEMENTS = array(
		'above' => 'Above the cart contents',
		'below' => 'Below the cart contents',
	);

	public const DEFAULT_PLACEMENT = 'above';

	public static function slug(): string {
		return 'wcap';
	}

	public static function label(): string {
		return __( 'Abandoned Cart Lite', 'ogdynamic' );
	}

	public static function is_available(): bool {
		return defined( 'WCAL_PLUGIN_VERSION' );
	}

	public static function feature_bit(): int {
		return FeatureFlags::WCAP;
	}

	public static function is_used( array $banners ): bool {
		foreach ( $banners as $banner ) {
			if ( ! empty( $banner['wcap'] ) ) {
				return true;
			}
		}

		return false;
	}

	public static function init(): void {
		add_filter( 'wcal_abandoned_cart_email_content_cart.link', array( Sources::class, 'capture_link' ), 10, 3 );
		add_filter( 'wcal_abandoned_cart_email_content_products.cart', array( self::class, 'render_banner' ), 10, 3 );
	}

	public static function status(): array {
		$available = self::is_available();
		$active    = false;

		foreach ( CartBanners::get_all() as $banner ) {
			if ( ! empty( $banner['wcap'] ) ) {
				$active = true;
				break;
			}
		}

		$note = $available
			? __( 'Assign a banner from any banner below — it renders personalized in every recovery email that shows the cart contents.', 'ogdynamic' )
			: __( 'Install and activate Abandoned Cart Lite for WooCommerce to insert banners into its abandoned cart recovery emails.', 'ogdynamic' );

		return array(
			'slug'       => self::slug(),
			'label'      => self::label(),
			'available'  => $available,
			'active'     => $active,
			'note'       => $note,
			'placements' => self::placement_options(),
		);
	}

	public static function placement_options(): array {
		$options = array();

		foreach ( self::PLACEMENTS as $value => $label ) {
			$options[] = array(
				'value' => $value,
				'label' => $label,
			);
		}

		return $options;
	}

	public static function resolvable_sources(): array {
		return array(
			'customer_first_name',
			'customer_last_name',
			'customer_full_name',
			'cart_total',
			'cart_items_count',
			'product_title',
			'product_price',
			'product_image',
			'product_sku',
		);
	}

	public static function send_context(): SendContext {
		return Sources::context();
	}

	public static function render_banner( $content, $unused, $cart ) {
		$content = is_string( $content ) ? $content : '';
		$banner  = self::assigned_banner();

		if ( null !== $banner && ! empty( $banner['id'] ) && is_object( $cart ) ) {
			Sources::set_cart( $cart );

			if ( Sources::renders_table() ) {
				$position = (string) ( $banner['wcap']['position'] ?? '' );

				if ( ! isset( self::PLACEMENTS[ $position ] ) ) {
					$position = self::DEFAULT_PLACEMENT;
				}

				$context = IntegrationManager::context();
				$params  = CartBanners::resolve_params( $banner, $context );
				$link    = (string) ( $banner['link'] ?? CartBanners::LINK_RECOVERY );

				$args = array(
					'link'          => ( CartBanners::LINK_RECOVERY === $link || CartBanners::LINK_NONE === $link ) ? $link : esc_url_raw( $link ),
					'alt'           => (string) $banner['name'],
					'recovery_url'  => $context->recovery_url(),
					'margin_top'    => (int) ( $banner['margin_top'] ?? 0 ),
					'margin_bottom' => (int) ( $banner['margin_bottom'] ?? 0 ),
				);

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image_markup() escapes its URL/alt/link attributes.
				$markup = CartBanners::image_markup( $banner, $params, $args );

				Sources::clear();

				return 'below' === $position ? $content . $markup : $markup . $content;
			}
		}

		Sources::clear();

		return $content;
	}

	protected static function assigned_banner(): ?array {
		foreach ( CartBanners::get_all() as $banner ) {
			if ( ! empty( $banner['wcap'] ) ) {
				return $banner;
			}
		}

		return null;
	}
}
