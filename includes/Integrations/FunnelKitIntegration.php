<?php
/**
 * FunnelKit Automations integration.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations;

use OGDynamic\CartBanners;
use OGDynamic\FeatureFlags;
use OGDynamic\Integrations\FunnelKit\BannerTag;
use OGDynamic\Integrations\FunnelKit\Sources;

class FunnelKitIntegration implements Integration {
	public const GROUP_LABEL = 'ogdynamic';

	public const SHORT_NAME = 'ogdynamic';

	public static function slug(): string {
		return 'funnelkit';
	}

	public static function label(): string {
		return __( 'FunnelKit Automations', 'ogdynamic' );
	}

	public static function is_available(): bool {
		return class_exists( 'BWFAN_Merge_Tag_Loader' );
	}

	public static function feature_bit(): int {
		return FeatureFlags::CART_BANNERS;
	}

	public static function is_used( array $banners ): bool {
		return array() !== $banners;
	}

	public static function status(): array {
		$available = self::is_available();

		return array(
			'slug'      => self::slug(),
			'label'     => self::label(),
			'available' => $available,
			'active'    => $available,
			'note'      => $available
				? __( 'Your banners are available as merge tags inside FunnelKit Automations emails.', 'ogdynamic' )
				: __( 'Install and activate FunnelKit Automations to insert banners into its abandoned cart emails.', 'ogdynamic' ),
		);
	}

	public static function init(): void {
		add_action( 'bwfan_merge_tags_loaded', array( self::class, 'register_merge_tags' ), 10 );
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

	public static function register_merge_tags(): void {
		if ( ! class_exists( 'BWFAN_Merge_Tag_Loader' ) || ! class_exists( 'BWFAN_Merge_Tag' ) ) {
			return;
		}

		foreach ( CartBanners::get_all() as $banner ) {
			if ( empty( $banner['id'] ) || empty( $banner['canvas_id'] ) ) {
				continue;
			}

			$class = self::tag_class( (string) $banner['id'] );

			if ( ! class_exists( $class ) ) {
				class_alias( BannerTag::class, $class );
			}

			BannerTag::$next_banner = $banner;

			\BWFAN_Merge_Tag_Loader::register( self::SHORT_NAME, $class, null, self::GROUP_LABEL );

			BannerTag::$next_banner = null;
		}
	}

	protected static function tag_class( string $id ): string {
		return 'OgdFkTag_' . strtoupper( preg_replace( '/[^0-9A-Za-z]/', '', $id ) ?? '' );
	}
}
