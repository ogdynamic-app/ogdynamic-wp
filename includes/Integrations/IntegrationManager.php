<?php
/**
 * Email-plugin integration registry.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations;

use OGDynamic\FeatureFlags;
use OGDynamic\Settings;

class IntegrationManager {
	public const INTEGRATIONS = array(
		FunnelKitIntegration::class,
		CartBountyIntegration::class,
		WcapIntegration::class,
	);

	public static function integrations(): array {
		$integrations = apply_filters( 'ogdynamic_integrations', self::INTEGRATIONS );

		if ( ! is_array( $integrations ) ) {
			return self::INTEGRATIONS;
		}

		$valid = array();

		foreach ( $integrations as $integration ) {
			if ( ! is_string( $integration ) || ! class_exists( $integration ) ) {
				continue;
			}

			if ( ! in_array( Integration::class, (array) class_implements( $integration ), true ) ) {
				continue;
			}

			$valid[] = $integration;
		}

		if ( array() === $valid ) {
			return self::INTEGRATIONS;
		}

		return array_values( array_unique( $valid ) );
	}

	public static function register(): void {
		foreach ( self::integrations() as $integration ) {
			if ( ! $integration::is_available() ) {
				continue;
			}

			$bit = method_exists( $integration, 'feature_bit' )
				? $integration::feature_bit()
				: FeatureFlags::CART_BANNERS;

			if ( ! FeatureFlags::enabled( $bit ) ) {
				continue;
			}

			$integration::init();
		}
	}

	public static function status(): array {
		$integrations = array();

		foreach ( self::integrations() as $integration ) {
			$integrations[] = $integration::status();
		}

		return $integrations;
	}

	public static function sources(): array {
		$resolvable = array();

		foreach ( self::integrations() as $integration ) {
			if ( $integration::is_available() ) {
				$resolvable = array_merge( $resolvable, $integration::resolvable_sources() );
			}
		}

		$sources = array();

		foreach ( CartBannerSources::catalog() as $source ) {
			if ( in_array( $source['key'], CartBannerSources::CORE_KEYS, true ) || in_array( $source['key'], $resolvable, true ) ) {
				$sources[] = $source;
			}
		}

		$offered = apply_filters( 'ogdynamic_email_banner_sources', $sources );

		if ( ! is_array( $offered ) ) {
			$offered = $sources;
		}

		return self::sanitize_source_entries( $offered );
	}

	protected static function sanitize_source_entries( array $entries ): array {
		$valid = array();

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$key   = isset( $entry['key'] ) ? sanitize_key( (string) $entry['key'] ) : '';
			$label = isset( $entry['label'] ) ? sanitize_text_field( (string) $entry['label'] ) : '';

			if ( '' === $key || ! preg_match( '/^[a-z0-9_]{2,64}$/', $key ) || '' === $label ) {
				continue;
			}

			$type = isset( $entry['type'] ) ? sanitize_key( (string) $entry['type'] ) : 'text';

			$valid[ $key ] = array(
				'key'   => $key,
				'label' => $label,
				'group' => isset( $entry['group'] ) ? sanitize_text_field( (string) $entry['group'] ) : '',
				'type'  => in_array( $type, array( 'text', 'image' ), true ) ? $type : 'text',
			);
		}

		return array_values( $valid );
	}

	public static function context(): SendContext {
		foreach ( self::integrations() as $integration ) {
			if ( ! $integration::is_available() ) {
				continue;
			}

			$context = $integration::send_context();

			if ( ! $context->is_empty() ) {
				return $context;
			}
		}

		return SendContext::from_array( array() );
	}

	public static function resolve_sources( array $keys, ?SendContext $context = null ): array {
		$context  = $context ?? self::context();
		$resolved = array();

		foreach ( $keys as $key ) {
			$core = CartBannerSources::core_resolve( (string) $key );

			$resolved[ (string) $key ] = '' !== $core ? $core : $context->get( (string) $key );
		}

		$filtered = apply_filters( 'ogdynamic_email_banner_resolved_sources', $resolved, $keys );

		if ( is_array( $filtered ) ) {
			$resolved = $filtered;
		}

		foreach ( $resolved as $key => $value ) {
			if ( is_numeric( $value ) ) {
				$resolved[ $key ] = (string) $value;
				continue;
			}

			if ( ! is_string( $value ) ) {
				unset( $resolved[ $key ] );
			}
		}

		return $resolved;
	}

	public static function resolve_source( string $key ): string {
		return self::resolve_sources( array( $key ) )[ $key ] ?? '';
	}

	public static function recovery_url(): string {
		return self::context()->recovery_url();
	}
}
