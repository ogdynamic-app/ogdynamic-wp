<?php
/**
 * CartBounty integration.
 *
 * @package OGD
 */

namespace OGDynamic\Integrations;

use OGDynamic\CartBanners;
use OGDynamic\FeatureFlags;
use OGDynamic\Integrations\CartBounty\Sources;

class CartBountyIntegration implements Integration {
	public const PLACEMENTS = array(
		'before_title' => 'Above the heading',
		'after_title'  => 'Below the heading',
		'after_intro'  => 'After the content text',
		'after_button' => 'Below the button',
		'footer_start' => 'In the footer',
	);

	public const DEFAULT_PLACEMENT = 'after_intro';

	public static function init(): void {
		add_filter( 'cartbounty_automation_unsubscribe_url', array( Sources::class, 'capture' ), 10, 2 );

		foreach ( array_keys( self::PLACEMENTS ) as $placement ) {
			add_action( "cartbounty_automation_{$placement}", array( self::class, 'render_banner' ) );
		}

		add_action( 'wp_ajax_email_preview', array( self::class, 'capture_preview_step' ), 9 );
		add_action( 'wp_ajax_send_test', array( self::class, 'capture_preview_step' ), 9 );

		if ( self::is_pro_active() ) {
			foreach ( array( 'light', 'rows', 'columns' ) as $template ) {
				foreach ( array_keys( self::PLACEMENTS ) as $position ) {
					foreach ( range( 1, 4 ) as $step ) {
						add_action( "cartbounty_pro_automation_{$template}_{$position}_{$step}", array( self::class, 'render_banner' ) );
					}
				}
			}
		}
	}

	protected static function is_pro_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin = 'woo-save-abandoned-carts-pro/cartbounty-pro-abandoned-carts.php';

		return is_plugin_active( $plugin ) || is_plugin_active_for_network( $plugin );
	}

	public static function is_available(): bool {
		return defined( 'CARTBOUNTY_VERSION_NUMBER' );
	}

	public static function feature_bit(): int {
		return FeatureFlags::CARTBOUNTY;
	}

	public static function is_used( array $banners ): bool {
		foreach ( $banners as $banner ) {
			if ( ! empty( $banner['cartbounty'] ) ) {
				return true;
			}
		}

		return false;
	}

	public static function slug(): string {
		return 'cartbounty';
	}

	public static function label(): string {
		return __( 'CartBounty', 'ogdynamic' );
	}

	public static function status(): array {
		$available = self::is_available();
		$active    = false;

		foreach ( CartBanners::get_all() as $banner ) {
			if ( ! empty( $banner['cartbounty'] ) ) {
				$active = true;
				break;
			}
		}

		$note = $available
			? __( 'Assign a banner to a recovery email from any banner below — it renders personalized for every recipient of that email.', 'ogdynamic' )
			: __( 'Install and activate CartBounty to insert banners into its abandoned cart recovery emails.', 'ogdynamic' );

		return array(
			'slug'       => self::slug(),
			'label'      => self::label(),
			'available'  => $available,
			'active'     => $active,
			'note'       => $note,
			'emails'     => self::emails(),
			'placements' => self::placement_options(),
		);
	}

	public static function emails(): array {
		$steps = get_option( 'cartbounty_automation_steps' );

		if ( ! is_array( $steps ) || array() === $steps ) {
			$max  = defined( 'CARTBOUNTY_MAX_STEPS' ) ? (int) constant( 'CARTBOUNTY_MAX_STEPS' ) : 3;
			$keys = range( 0, max( 1, $max ) - 1 );
		} else {
			$keys = array_keys( $steps );
		}

		$names = array( 'First email', 'Second email', 'Third email', 'Fourth email' );

		$emails = array();
		foreach ( $keys as $key ) {
			if ( ! is_int( $key ) ) {
				continue;
			}

			$emails[] = array(
				'id'      => $key,
				'name'    => $names[ $key ] ?? sprintf( /* translators: %d: email number. */ __( 'Email %d', 'ogdynamic' ), $key + 1 ),
				'enabled' => isset( $steps[ $key ]['enabled'] ),
			);
		}

		return $emails;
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

	public static function render_banner(): void {
		$hook       = (string) current_action();
		$step       = self::hook_step( $hook ) ?? Sources::current_step();
		$assignment = null === $step ? null : self::assignment_for( $step );

		if ( null !== $assignment && self::placement_matches( $assignment['placement'], $hook ) ) {
			$banner = $assignment['banner'];

			if ( ! empty( $banner['id'] ) ) {
				$context = IntegrationManager::context();
				$params  = CartBanners::resolve_params( $banner, $context );
				$args    = array(
					'link'          => (string) ( $banner['link'] ?? CartBanners::LINK_RECOVERY ),
					'alt'           => (string) $banner['name'],
					'recovery_url'  => $context->recovery_url(),
					'margin_top'    => (int) ( $banner['margin_top'] ?? 0 ),
					'margin_bottom' => (int) ( $banner['margin_bottom'] ?? 0 ),
				);

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image_markup() escapes its URL/alt/link attributes.
				echo CartBanners::image_markup( $banner, $params, $args );

				Sources::clear();
				return;
			}
		}

		if ( 'cartbounty_automation_footer_start' === $hook ) {
			Sources::clear();
		}
	}

	public static function capture_preview_step(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- read-only context; CartBounty's own callback verifies the nonce.
		$step = isset( $_POST['step'] ) ? absint( wp_unslash( $_POST['step'] ) ) : -1;

		if ( $step >= 0 ) {
			Sources::set_preview_step( $step );
		}
	}

	protected static function assignment_for( int $step ): ?array {
		foreach ( CartBanners::get_all() as $banner ) {
			$assignment = $banner['cartbounty'] ?? null;

			if ( ! is_array( $assignment ) || (int) ( $assignment['email'] ?? -1 ) !== $step ) {
				continue;
			}

			$placement = (string) ( $assignment['placement'] ?? '' );

			return array(
				'banner'    => $banner,
				'placement' => isset( self::PLACEMENTS[ $placement ] ) ? $placement : self::DEFAULT_PLACEMENT,
			);
		}

		return null;
	}

	protected static function placement_matches( string $placement, string $hook ): bool {
		if ( ! isset( self::PLACEMENTS[ $placement ] ) ) {
			$placement = self::DEFAULT_PLACEMENT;
		}

		if ( 0 === strpos( $hook, 'cartbounty_pro_automation_' ) ) {
			return 1 === preg_match( '/_' . $placement . '_\d+$/', $hook );
		}

		return 'cartbounty_automation_' . $placement === $hook;
	}

	protected static function hook_step( string $hook ): ?int {
		if ( 1 !== preg_match( '/^cartbounty_pro_automation_[a-z]+_[a-z_]+_(\d+)$/', $hook, $matches ) ) {
			return null;
		}

		return max( 0, (int) $matches[1] - 1 );
	}
}
