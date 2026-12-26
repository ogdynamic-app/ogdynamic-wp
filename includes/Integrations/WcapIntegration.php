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
	/** Merge-tag stem — the full tag is `{{ogd_cart_banner_{id}}}`, as in FunnelKit. */
	public const TAG_PREFIX = 'ogd_cart_banner_';

	public const TAG_PATTERN = '/\{\{\s*ogd_cart_banner_([a-f0-9]{12})\s*\}\}/i';

	public static function slug(): string {
		return 'wcap';
	}

	public static function label(): string {
		return __( 'Abandoned Cart Lite', 'ogdynamic' );
	}

	public static function is_available(): bool {
		return defined( 'WCAL_PLUGIN_VERSION' );
	}

	/**
	 * Every banner gets a merge tag, so — like FunnelKit — the integration
	 * rides on the banners bit instead of deriving a bit of its own.
	 */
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
				? __( 'Your banners are available as merge tags inside Abandoned Cart Lite reminder emails.', 'ogdynamic' )
				: __( 'Install and activate Abandoned Cart Lite for WooCommerce to insert banners into its abandoned cart emails.', 'ogdynamic' ),
		);
	}

	/**
	 * Tyche replaces only its own merge codes, so a pasted
	 * `{{ogd_cart_banner_{id}}}` survives in the template body until we swap
	 * it in — and both of its send modes (plain and WooCommerce-template)
	 * end in core's wp_mail(), which is where the swap happens. The admin
	 * "preview email" screens never get that far: wcal_preview_emails()
	 * reads the saved body straight from Tyche's table, swaps only its own
	 * merge codes and echoes the HTML with no filter — so the swap happens
	 * by buffering that output instead.
	 */
	public static function init(): void {
		add_filter( 'wcal_abandoned_cart_email_content_cart.link', array( Sources::class, 'capture' ), 10, 3 );
		add_filter( 'wp_mail', array( self::class, 'render_tags' ) );
		add_action( 'admin_init', array( self::class, 'buffer_preview' ), 9 );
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

	/**
	 * `wp_mail` filter: swap the merge tags for the banner markup.
	 *
	 * Recipient data needs positive proof: a capture only ever personalizes
	 * the mail addressed to its own recipient — Tyche hands the same
	 * `user_email` it sends to — and that mail clears it, tag or not. Another
	 * plugin's mail that slips out between the capture and Tyche's own send
	 * is left alone, capture included. A tagged mail without a matching
	 * capture (Tyche's "send test" builds a demo body behind differently
	 * named filters; a future send path might fire none of them) renders the
	 * designed defaults, unlinked — never raw tag text, never someone else's
	 * cart.
	 *
	 * @param mixed $atts wp_mail()'s compacted arguments.
	 * @return mixed The arguments, tags replaced.
	 */
	public static function render_tags( $atts ) {
		if ( ! is_array( $atts ) ) {
			return $atts;
		}

		$message = isset( $atts['message'] ) && is_string( $atts['message'] ) ? $atts['message'] : null;
		$matched = Sources::pending() && self::addressed_to_recipient( $atts['to'] ?? null );

		if ( null === $message || false === stripos( $message, self::TAG_PREFIX ) ) {
			if ( $matched ) {
				Sources::clear();
			}

			return $atts;
		}

		// One context per mail, however many tags it carries.
		$context  = $matched ? IntegrationManager::context() : null;
		$rendered = preg_replace_callback(
			self::TAG_PATTERN,
			static function ( array $matches ) use ( $context ): string {
				return self::render_tag( strtolower( $matches[1] ), $context );
			},
			$message
		);

		// A failed replacement must never blank the email.
		if ( is_string( $rendered ) ) {
			$atts['message'] = $rendered;
		}

		if ( $matched ) {
			Sources::clear();
		}

		return $atts;
	}

	protected static function render_tag( string $id, ?SendContext $context ): string {
		$banner = CartBanners::get( $id );

		if ( null === $banner || '' === (string) ( $banner['image_id'] ?? '' ) ) {
			return '';
		}

		// A cart whose last product is gone gets no cart table from Tyche —
		// no numbers to mirror, so it shows the designed defaults too.
		$personalized = null !== $context && Sources::renders_table();

		return CartBanners::image_markup(
			$banner,
			$personalized ? CartBanners::resolve_params( $banner, $context ) : array(),
			array(
				'link'          => (string) ( $banner['link'] ?? CartBanners::LINK_RECOVERY ),
				'alt'           => (string) ( $banner['name'] ?? '' ),
				'recovery_url'  => null !== $context ? $context->recovery_url() : '',
				'margin_top'    => (int) ( $banner['margin_top'] ?? 0 ),
				'margin_bottom' => (int) ( $banner['margin_bottom'] ?? 0 ),
			)
		);
	}

	/**
	 * Wrap Tyche's email preview output so our merge tags render there too.
	 *
	 * `wcal_preview_emails()` (admin_init, priority 10) prints the preview
	 * and exit()s — no filter to hang a render on — so this opens an output
	 * buffer before it runs, and PHP flushes the buffer through the callback
	 * at the exit. Only the two preview GET params are checked; Tyche's own
	 * handler enforces the nonce and capability, and its "Security check"
	 * die passes through the callback unchanged.
	 */
	public static function buffer_preview(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only; Tyche's own handler gates this request.
		if ( ! isset( $_GET['wcal_preview_mail'] ) && ! isset( $_GET['wcal_preview_woocommerce_mail'] ) ) {
			return;
		}

		ob_start( array( self::class, 'render_preview' ) );
	}

	/**
	 * Output-buffer callback for the preview screens. They fire no cron
	 * filters, so no capture exists — the banner renders its designed
	 * defaults, unlinked, exactly like the send-test mail. A failed
	 * replacement must never blank the preview.
	 *
	 * @param string $html The buffered preview page.
	 * @return string The page, tags replaced.
	 */
	public static function render_preview( string $html ): string {
		if ( false === stripos( $html, self::TAG_PREFIX ) ) {
			return $html;
		}

		$rendered = preg_replace_callback(
			self::TAG_PATTERN,
			static function ( array $matches ): string {
				return self::render_tag( strtolower( $matches[1] ), null );
			},
			$html
		);

		return is_string( $rendered ) ? $rendered : $html;
	}

	/**
	 * Whether a mail goes to the captured recipient. Anything addressed
	 * elsewhere is not theirs, whatever it contains.
	 *
	 * @param mixed $to wp_mail()'s `to` — a string or an array of addresses.
	 */
	protected static function addressed_to_recipient( $to ): bool {
		$recipient = Sources::recipient();

		if ( '' === $recipient ) {
			return false;
		}

		if ( is_array( $to ) ) {
			$to = implode( ', ', array_filter( $to, 'is_string' ) );
		}

		return is_string( $to ) && false !== stripos( $to, $recipient );
	}
}
