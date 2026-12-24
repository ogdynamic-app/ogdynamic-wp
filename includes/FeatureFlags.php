<?php
/**
 * Feature usage flags.
 *
 * @package OGD
 */

namespace OGDynamic;

class FeatureFlags {
	public const OG_MAPPINGS = 1;

	public const CART_BANNERS = 2;

	public const CARTBOUNTY = 4;

	public const OG_DEFAULT = 8;

	public const WCAP = 16;

	private const OPTION_KEY = 'unused_features';

	private const PREFIXES = array(
		self::OG_MAPPINGS  => Template::POST_TYPE_KEY_PREFIX,
		self::CART_BANNERS => CartBanners::OPTION_PREFIX,
	);

	public static function enabled( int $feature ): bool {
		$unused = Settings::get( self::OPTION_KEY, null );

		return null === $unused || ( ( (int) $unused ) & $feature ) === 0;
	}

	public static function set( int $feature, bool $used ): void {
		$unused = (int) Settings::get( self::OPTION_KEY, 0 );
		$unused = $used ? ( $unused & ~$feature ) : ( $unused | $feature );

		Settings::update( self::OPTION_KEY, (string) $unused, true );
	}

	public static function refresh( int $feature ): void {
		$prefix = self::PREFIXES[ $feature ] ?? '';

		if ( '' === $prefix ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$used = null !== $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1",
				$wpdb->esc_like( Settings::PREFIX . $prefix ) . '%'
			)
		);

		self::set( $feature, $used );
	}

	public static function refresh_all(): void {
		foreach ( array_keys( self::PREFIXES ) as $feature ) {
			if ( self::CART_BANNERS === $feature ) {
				continue;
			}

			self::refresh( $feature );
		}

		self::refresh_og_default();

		$banners = CartBanners::scan_all();

		self::set( self::CART_BANNERS, array() !== $banners );

		foreach ( Integrations\IntegrationManager::integrations() as $integration ) {
			if ( ! method_exists( $integration, 'feature_bit' ) || ! method_exists( $integration, 'is_used' ) ) {
				continue;
			}

			self::set( $integration::feature_bit(), $integration::is_used( $banners ) );
		}
	}

	public static function refresh_og_default(): void {
		self::set( self::OG_DEFAULT, array() !== Template::get_mapping( 'default' ) );
	}
}
