<?php
/**
 * FunnelKit merge tag for a single cart banner.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations\FunnelKit;

use OGDynamic\CartBanners;
use OGDynamic\Integrations\FunnelKitIntegration;
use OGDynamic\Integrations\IntegrationManager;

class BannerTag extends \BWFAN_Merge_Tag {
	protected $banner = array();

	public static ?array $next_banner = null;

	public static function get_instance(): self {
		return new static();
	}

	public function __construct() {
		$banner       = is_array( self::$next_banner ) ? self::$next_banner : array();
		$this->banner = $banner;

		$id = (string) ( $banner['id'] ?? '' );

		$this->tag_name        = 'ogd_cart_banner_' . $id;
		$this->tag_description = ! empty( $banner['name'] )
			? sprintf( /* translators: %s: Banner name. */
				__( 'Banner: %s', 'ogdynamic' ),
				(string) $banner['name']
			)
			: __( 'Personalized cart banner', 'ogdynamic' );

		add_shortcode( 'bwfan_' . $this->tag_name, array( $this, 'parse_shortcode' ) );

		$this->support_fallback = false;
		$this->is_crm_broadcast = true;
	}

	public function get_slug() {
		return $this->tag_name;
	}

	public function parse_shortcode( $atts ): string {
		$atts = is_array( $atts ) ? $atts : array();

		if ( array() === $this->banner ) {
			return '';
		}

		if ( true === \BWFAN_Merge_Tag_Loader::get_data( 'is_preview' ) ) {
			$markup = CartBanners::image_markup(
				$this->banner,
				array(),
				array(
					'link'          => CartBanners::LINK_NONE,
					'alt'           => $this->tag_description,
					'margin_top'    => (int) ( $this->banner['margin_top'] ?? 0 ),
					'margin_bottom' => (int) ( $this->banner['margin_bottom'] ?? 0 ),
				)
			);

			return (string) $this->parse_shortcode_output( $markup, $atts );
		}

		$context = IntegrationManager::context();
		$params  = CartBanners::resolve_params( $this->banner, $context );
		$params  = CartBanners::apply_attr_overrides( $params, $atts );

		$link = isset( $atts['link'] ) ? (string) $atts['link'] : '';
		if ( '' === $link ) {
			$link = (string) ( $this->banner['link'] ?? CartBanners::LINK_RECOVERY );
		}

		if ( CartBanners::LINK_RECOVERY !== $link && CartBanners::LINK_NONE !== $link ) {
			$link = esc_url_raw( $link );
		}

		$markup = CartBanners::image_markup(
			$this->banner,
			$params,
			array(
				'link'          => $link,
				'alt'           => isset( $atts['alt'] ) && '' !== $atts['alt'] ? sanitize_text_field( (string) $atts['alt'] ) : $this->tag_description,
				'width'         => isset( $atts['width'] ) ? absint( $atts['width'] ) : 0,
				'recovery_url'  => $context->recovery_url(),
				'margin_top'    => (int) ( $this->banner['margin_top'] ?? 0 ),
				'margin_bottom' => (int) ( $this->banner['margin_bottom'] ?? 0 ),
			)
		);

		return (string) $this->parse_shortcode_output( $markup, $atts );
	}
}
