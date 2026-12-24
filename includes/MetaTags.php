<?php
/**
 * Frontend Open Graph/Twitter meta output.
 *
 * Outputs OG image meta tags and integrates with SEO plugins.
 *
 * @package OGD
 */

namespace OGDynamic;

class MetaTags {
	private static $output_via_plugins = false;

	public static function register(): void {
		if ( self::is_rank_math_active() ) {
			self::handle_rank_math_og();
		}

		if ( self::is_yoast_seo_active() ) {
			self::handle_yoast_seo_filters();
		}

		if ( self::is_aioseo_active() ) {
			self::handle_aioseo_filters();
		}

		if ( self::is_seopress_active() ) {
			self::register_seopress_filters();
		}

		if ( self::is_the_seo_framework_active() ) {
			self::register_the_seo_framework_filters();
		}

		if ( self::is_squirrly_seo_active() ) {
			self::register_squirrly_seo_filters();
		}

		if ( self::is_slim_seo_active() ) {
			self::register_slim_seo_filters();
		}

		add_action( 'wp_head', array( self::class, 'output' ) );
	}

	public static function handle_rank_math_og(): void {
		self::$output_via_plugins = true;

		add_filter(
			'rank_math/opengraph/twitter/image',
			function ( $attachment_url ) {
				if ( ! ImageGenerator::has_generated_image() || ! ImageGenerator::has_twitter_image() ) {
					return $attachment_url;
				}

				return ImageGenerator::get_twitter_image_url();
			}
		);

		add_filter(
			'rank_math/opengraph/facebook/image',
			function ( $attachment_url ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_url() : $attachment_url;
			}
		);

		add_filter(
			'rank_math/opengraph/facebook/image_array',
			function ( $urls ) {
				if ( ! ImageGenerator::has_generated_image() ) {
					return $urls;
				}

				return array(
					'width'  => ImageGenerator::get_image_width(),
					'height' => ImageGenerator::get_image_height(),
					'url'    => ImageGenerator::get_image_url(),
				);
			}
		);
	}

	public static function output(): void {
		if ( self::$output_via_plugins || ! ImageGenerator::has_generated_image() ) {
			return;
		}

		printf(
			'<!-- ogdynamic -->
<meta property="og:image" content="%s" />
<meta property="og:image:width" content="%d" />
<meta property="og:image:height" content="%d" />
%s<!-- /ogdynamic -->
',
			esc_url( ImageGenerator::get_image_url() ),
			intval( ImageGenerator::get_image_width() ),
			intval( ImageGenerator::get_image_height() ),
			ImageGenerator::has_twitter_image()
				? sprintf(
					'<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:image" content="%s" />
',
					esc_url( ImageGenerator::get_twitter_image_url() )
				)
				: ''
		);
	}

	private static function handle_yoast_seo_filters(): void {
		self::$output_via_plugins = true;

		add_filter(
			'wpseo_opengraph_image',
			static function ( $image ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_url() : $image;
			}
		);

		add_filter(
			'wpseo_twitter_image',
			static function ( $image ) {
				if ( ! ImageGenerator::has_generated_image() || ! ImageGenerator::has_twitter_image() ) {
					return $image;
				}

				return ImageGenerator::get_twitter_image_url();
			}
		);

		add_filter(
			'wpseo_opengraph_image_type',
			static function ( $type ) {
				return ImageGenerator::has_generated_image() ? false : $type;
			}
		);

		add_filter(
			'wpseo_opengraph_image_width',
			static function ( $width ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_width() : $width;
			}
		);

		add_filter(
			'wpseo_opengraph_image_height',
			static function ( $height ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_height() : $height;
			}
		);
	}

	private static function handle_aioseo_filters(): void {
		self::$output_via_plugins = true;

		add_filter(
			'aioseo_facebook_tags',
			static function ( $tags ) {
				if ( ! ImageGenerator::has_generated_image() || ! is_array( $tags ) ) {
					return $tags;
				}

				$tags['og:image']        = ImageGenerator::get_image_url();
				$tags['og:image:width']  = ImageGenerator::get_image_width();
				$tags['og:image:height'] = ImageGenerator::get_image_height();

				return $tags;
			}
		);

		add_filter(
			'aioseo_twitter_tags',
			static function ( $tags ) {
				if ( ! ImageGenerator::has_generated_image() || ! ImageGenerator::has_twitter_image() || ! is_array( $tags ) ) {
					return $tags;
				}

				$tags['twitter:image'] = ImageGenerator::get_twitter_image_url();

				return $tags;
			}
		);
	}

	private static function register_seopress_filters(): void {
		add_filter(
			'seopress_social_og_thumb',
			static function ( $image ) {
				return ImageGenerator::has_generated_image() ? '' : $image;
			}
		);
		add_filter(
			'seopress_social_twitter_card_thumb',
			static function ( $image ) {
				return ImageGenerator::has_generated_image() ? '' : $image;
			}
		);

		add_filter(
			'seopress_social_twitter_card_summary',
			static function ( $card ) {
				return ImageGenerator::has_generated_image() ? '' : $card;
			}
		);
	}

	private static function register_the_seo_framework_filters(): void {
		add_filter(
			'the_seo_framework_meta_render_data',
			static function ( $tags ) {
				if ( ! ImageGenerator::has_generated_image() || ! is_array( $tags ) ) {
					return $tags;
				}

				$removed_tags = array(
					'og:image',
					'og:image:height',
					'og:image:secure_url',
					'og:image:type',
					'og:image:width',
					'twitter:card',
					'twitter:image',
					'twitter:image:alt',
				);

				foreach ( $tags as $key => $tag ) {
					$attributes = is_array( $tag ) && isset( $tag['attributes'] ) && is_array( $tag['attributes'] )
						? $tag['attributes']
						: array();
					$name       = $attributes['property'] ?? $attributes['name'] ?? '';

					if ( in_array( $name, $removed_tags, true ) ) {
						unset( $tags[ $key ] );
					}
				}

				return $tags;
			}
		);
	}

	private static function register_squirrly_seo_filters(): void {
		add_filter(
			'sq_open_graph',
			static function ( $tags ) {
				if ( ! ImageGenerator::has_generated_image() || ! is_array( $tags ) ) {
					return $tags;
				}

				unset(
					$tags['og:image'],
					$tags['og:image:secure_url'],
					$tags['og:image:width'],
					$tags['og:image:height'],
					$tags['og:image:type']
				);

				return $tags;
			},
			11
		);

		add_filter(
			'sq_twitter_card',
			static function ( $tags ) {
				if ( ! ImageGenerator::has_generated_image() || ! is_array( $tags ) ) {
					return $tags;
				}

				unset(
					$tags['twitter:card'],
					$tags['twitter:image']
				);

				return $tags;
			},
			11
		);
	}

	private static function register_slim_seo_filters(): void {
		self::$output_via_plugins = true;

		add_filter(
			'slim_seo_open_graph_image',
			static function ( $image ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_url() : $image;
			}
		);

		add_filter(
			'slim_seo_open_graph_image_width',
			static function ( $width ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_width() : $width;
			}
		);

		add_filter(
			'slim_seo_open_graph_image_height',
			static function ( $height ) {
				return ImageGenerator::has_generated_image() ? ImageGenerator::get_image_height() : $height;
			}
		);

		add_filter(
			'slim_seo_twitter_card_image',
			static function ( $image ) {
				if ( ! ImageGenerator::has_generated_image() || ! ImageGenerator::has_twitter_image() ) {
					return $image;
				}

				return ImageGenerator::get_twitter_image_url();
			}
		);
	}

	private static function is_rank_math_active(): bool {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	private static function is_yoast_seo_active(): bool {
		return defined( 'WPSEO_VERSION' ) || function_exists( 'YoastSEO' );
	}

	private static function is_aioseo_active(): bool {
		return defined( 'AIOSEO_VERSION' )
			|| function_exists( 'aioseo' );
	}

	private static function is_seopress_active(): bool {
		return defined( 'SEOPRESS_VERSION' )
			|| self::is_plugin_active( 'wp-seopress/seopress.php' );
	}

	private static function is_the_seo_framework_active(): bool {
		return function_exists( 'the_seo_framework' )
			|| self::is_plugin_active( 'autodescription/autodescription.php' );
	}

	private static function is_squirrly_seo_active(): bool {
		return defined( 'SQ_VERSION' )
			|| self::is_plugin_active( 'squirrly-seo/squirrly.php' );
	}

	private static function is_slim_seo_active(): bool {
		return defined( 'SLIM_SEO_VER' )
			|| self::is_plugin_active( 'slim-seo/slim-seo.php' );
	}

	private static function is_plugin_active( string $plugin ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin ) || is_plugin_active_for_network( $plugin );
	}
}
