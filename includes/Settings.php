<?php
/**
 * Plugin settings access.
 *
 * @package OGD
 */

namespace OGDynamic;

class Settings {
	public const PREFIX = 'ogdy_';

	public static function get( string $key, $fallback = false ) {
		return get_option( self::option_name( $key ), $fallback );
	}

	public static function update( string $key, $value, bool $autoload = false ): bool {
		return update_option( self::option_name( $key ), $value, $autoload );
	}

	public static function delete( string $key ): bool {
		return delete_option( self::option_name( $key ) );
	}

	public static function get_transient( string $key, $fallback = false ) {
		$transient = get_transient( self::option_name( $key ) );
		return false === $transient ? $fallback : $transient;
	}

	public static function set_transient( string $key, $value, int $expiration = 0 ): bool {
		return set_transient( self::option_name( $key ), $value, $expiration );
	}

	public static function delete_transient( string $key ): bool {
		return delete_transient( self::option_name( $key ) );
	}

	public static function get_refresh_token(): string {
		return (string) self::get( 'oauth_refresh_token', '' );
	}

	private static function option_name( string $key ): string {
		return self::PREFIX . $key;
	}
}
