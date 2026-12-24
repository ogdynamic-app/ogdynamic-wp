<?php
/**
 * Main plugin coordinator.
 *
 * @package OGD
 */

namespace OGDynamic;

use OGDynamic\Traits\Singleton;

final class OGDynamic {
	use Singleton;

	public function boot(): void {
		RestController::init();
		Block::register();

		if ( FeatureFlags::enabled( FeatureFlags::CART_BANNERS ) ) {
			CartBanners::register_shortcode();
		}

		Integrations\IntegrationManager::register();

		if ( is_admin() ) {
			Admin::register();
		} elseif ( FeatureFlags::enabled( FeatureFlags::OG_MAPPINGS ) ) {
			MetaTags::register();
		}
	}
}
