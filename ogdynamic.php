<?php
/**
 * Plugin Name: ogdynamic – Open Graph Image Generator, Social Media Images & Email Banners
 * Plugin URI: https://ogdynamic.com
 * Description: Image generator for WordPress: auto-generate dynamic Open Graph (OG) images, social media images, banners and personalized abandoned-cart email images for every post, page, WooCommerce product and archive — generated and served from a fast CDN, with zero server load. Twitter/X card images included, ACF ready, and SEO-plugin friendly (Yoast SEO, Rank Math, AIOSEO, SEOPress and more).
 * Version: 0.7.0
 * Author: mehedimi
 * Author URI: https://mehedi.im
 * Text Domain: ogdynamic
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 7.0
 * Requires PHP: 7.4
 *
 * @package OGD
 */

use OGDynamic\FeatureFlags;
use OGDynamic\OGDynamic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OGDYNAMIC_VERSION', '0.7.0' );
define( 'OGDYNAMIC_PATH', plugin_dir_path( __FILE__ ) );
define( 'OGDYNAMIC_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'OGDYNAMIC_API' ) ) {
	define( 'OGDYNAMIC_API', 'https://ogdynamic.com/api' );
}

if ( ! defined( 'OGDYNAMIC_CDN' ) ) {
	define( 'OGDYNAMIC_CDN', 'https://cdn.ogdynamic.com/' );
}

define( 'OGDYNAMIC_CLIENT_ID', '019e3b00-cb44-7141-998d-afc08913d5d1' );

$ogdynamic_autoload = OGDYNAMIC_PATH . 'vendor/autoload.php';

if ( ! file_exists( $ogdynamic_autoload ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'ogdynamic requires Composer autoload files. Run composer install or composer dump-autoload in the plugin directory.', 'ogdynamic' ) . '</p></div>';
		}
	);

	return;
}

require_once $ogdynamic_autoload;

register_activation_hook(
	__FILE__,
	static function () {
		FeatureFlags::refresh_all();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		OGDynamic::instance()->boot();
	}
);
