<?php
/**
 * Block editor REST API endpoints.
 *
 * @package OGD
 */

namespace OGDynamic\Controllers;

use OGDynamic\OAuth;
use OGDynamic\RestController;
use OGDynamic\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class BlockController {
	public const META_HASH = '_ogdynamic_hash';

	public const META_CANVAS_ID = '_ogdynamic_canvas_id';

	public const META_PARAMS = '_ogdynamic_params';

	public const META_SOURCE_URL = '_ogdynamic_source_url';

	// SaaS `images.type` values and their CDN path segments.
	private const IMAGE_TYPE_CANVAS    = 1;
	private const IMAGE_TYPE_SLIDESHOW = 2;
	private const IMAGE_TYPE_RULE_SET  = 3;

	private const IMAGE_PATHS = array(
		self::IMAGE_TYPE_CANVAS    => 'c',
		self::IMAGE_TYPE_SLIDESHOW => 'g',
		self::IMAGE_TYPE_RULE_SET  => 'r',
	);

	private const ALLOWED_MIMES = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/webp' => 'webp',
		'image/gif'  => 'gif',
	);

	private const FORMATS = array( 'png', 'webp', 'jpeg' );

	public static function init(): void {
		register_rest_route(
			RestController::NAMESPACE,
			'/block/images',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_images' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'cursor' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		$id_arg = array(
			'required'          => true,
			'validate_callback' => array( TemplatesController::class, 'validate_template_id' ),
			'sanitize_callback' => array( TemplatesController::class, 'sanitize_template_id' ),
		);

		$variant_arg = array(
			'required'          => false,
			'default'           => '',
			'validate_callback' => array( self::class, 'validate_variant_id' ),
			'sanitize_callback' => array( TemplatesController::class, 'sanitize_template_id' ),
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/images/(?P<id>[0-9A-Za-z]{26})/fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_image_fields' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'id'      => $id_arg,
					'type'    => array(
						'required'          => false,
						'default'           => self::IMAGE_TYPE_CANVAS,
						'validate_callback' => array( self::class, 'validate_image_type' ),
						'sanitize_callback' => 'absint',
					),
					'variant' => $variant_arg,
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/canvases/(?P<id>[0-9A-Za-z]{26})/fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_canvas_fields' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'id'      => $id_arg,
					'variant' => $variant_arg,
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/slideshows/(?P<id>[0-9A-Za-z]{26})/fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_slideshow_fields' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'id' => $id_arg,
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/rule-sets/(?P<id>[0-9A-Za-z]{26})/fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_rule_set_fields' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'id' => $id_arg,
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/canvases',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_canvases' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'cursor' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/canvases/(?P<id>[0-9A-Za-z]{26})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_canvas' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'validate_callback' => array( TemplatesController::class, 'validate_template_id' ),
					),
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/block/generate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'generate' ),
				'permission_callback' => array( self::class, 'can_generate' ),
				'args'                => array(
					'image_id'     => array(
						'required'          => false,
						'validate_callback' => array( TemplatesController::class, 'validate_template_id' ),
						'sanitize_callback' => array( TemplatesController::class, 'sanitize_template_id' ),
					),
					'canvas_id'    => array(
						'required'          => false,
						'validate_callback' => array( TemplatesController::class, 'validate_template_id' ),
						'sanitize_callback' => array( TemplatesController::class, 'sanitize_template_id' ),
					),
					'image_type'   => array(
						'required'          => false,
						'default'           => self::IMAGE_TYPE_CANVAS,
						'validate_callback' => array( self::class, 'validate_image_type' ),
						'sanitize_callback' => 'absint',
					),
					'image_name'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'variant_id'   => array(
						'required'          => false,
						'default'           => '',
						'validate_callback' => array( self::class, 'validate_variant_id' ),
						'sanitize_callback' => array( TemplatesController::class, 'sanitize_template_id' ),
					),
					'variant_slug' => array(
						'required'          => false,
						'default'           => '',
						'validate_callback' => array( self::class, 'validate_variant_slug' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'params'       => array(
						'required'          => false,
						'default'           => array(),
						'validate_callback' => array( self::class, 'validate_params' ),
						'sanitize_callback' => array( self::class, 'sanitize_params' ),
					),
					'post_id'      => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'alt'          => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'format'       => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'png',
						'validate_callback' => array( self::class, 'validate_format' ),
					),
				),
			)
		);
	}

	public static function can_edit(): bool {
		return current_user_can( 'edit_posts' );
	}

	public static function can_generate(): bool {
		return current_user_can( 'edit_posts' ) && current_user_can( 'upload_files' );
	}

	public static function get_images( WP_REST_Request $request ) {
		$cursor = (string) $request->get_param( 'cursor' );

		$path = 'v1/images?include=imageable.variants';

		if ( '' !== $cursor ) {
			$path .= '&cursor=' . rawurlencode( $cursor );
		}

		$payload = self::api_get( $path );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$images = is_array( $payload['data'] ?? null ) ? $payload['data'] : array();

		return rest_ensure_response(
			array(
				'data'        => $images,
				'next_cursor' => self::next_cursor( $payload ),
			)
		);
	}

	/**
	 * Fields of any image, chosen by its SaaS `images.type` (1 canvas,
	 * 2 slideshow, 3 rule set); canvas variants answer through the `variant`
	 * id on the canvas fields endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function get_image_fields( WP_REST_Request $request ) {
		return self::fields_response(
			(int) $request->get_param( 'type' ),
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'variant' )
		);
	}

	public static function get_canvas_fields( WP_REST_Request $request ) {
		return self::fields_response(
			self::IMAGE_TYPE_CANVAS,
			(string) $request->get_param( 'id' ),
			(string) $request->get_param( 'variant' )
		);
	}

	public static function get_slideshow_fields( WP_REST_Request $request ) {
		return self::fields_response(
			self::IMAGE_TYPE_SLIDESHOW,
			(string) $request->get_param( 'id' )
		);
	}

	public static function get_rule_set_fields( WP_REST_Request $request ) {
		return self::fields_response(
			self::IMAGE_TYPE_RULE_SET,
			(string) $request->get_param( 'id' )
		);
	}

	protected static function fields_response( int $type, string $id, string $variant = '' ) {
		if ( ! isset( self::IMAGE_PATHS[ $type ] ) ) {
			return new WP_Error( 'ogd_invalid_image_type', __( 'Unexpected image type.', 'ogdynamic' ), array( 'status' => 400 ) );
		}

		$payload = self::api_get( self::fields_path( $type, $id, $variant ) );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		if ( ! array_key_exists( 'data', $payload ) ) {
			return new WP_Error( 'ogd_fields_invalid', __( 'Unexpected response from ogdynamic.', 'ogdynamic' ), array( 'status' => 502 ) );
		}

		return rest_ensure_response( $payload );
	}

	protected static function fields_path( int $type, string $id, string $variant = '' ): string {
		$id = rawurlencode( $id );

		if ( self::IMAGE_TYPE_RULE_SET === $type ) {
			return 'v1/rule-sets/' . $id . '/fields';
		}

		if ( self::IMAGE_TYPE_SLIDESHOW === $type ) {
			return 'v1/slideshows/' . $id . '/fields';
		}

		return 'v1/canvases/' . $id . '/fields' . ( '' !== $variant ? '?variant=' . rawurlencode( $variant ) : '' );
	}

	/**
	 * Legacy public-canvas listing. The block editor now uses `GET /block/images`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function get_canvases( WP_REST_Request $request ) {
		$cursor = (string) $request->get_param( 'cursor' );

		$path = 'v1/canvases?status=public';

		if ( '' !== $cursor ) {
			$path .= '&cursor=' . rawurlencode( $cursor );
		}

		$payload = self::api_get( $path );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$canvases = is_array( $payload['data'] ?? null ) ? $payload['data'] : array();

		return rest_ensure_response(
			array(
				'data'        => $canvases,
				'next_cursor' => self::next_cursor( $payload ),
			)
		);
	}

	private static function next_cursor( array $payload ): ?string {
		$cursor = $payload['next_cursor'] ?? ( $payload['meta']['next_cursor'] ?? null );

		return is_string( $cursor ) && '' !== $cursor ? $cursor : null;
	}

	/**
	 * Legacy canvas detail for the block. The block editor now reads fields
	 * from the per-type fields endpoints.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function get_canvas( WP_REST_Request $request ) {
		$canvas = self::fetch_canvas( (string) $request->get_param( 'id' ) );

		if ( is_wp_error( $canvas ) ) {
			return $canvas;
		}

		return rest_ensure_response( array( 'data' => $canvas ) );
	}

	public static function generate( WP_REST_Request $request ) {
		$params  = $request->get_param( 'params' );
		$params  = is_array( $params ) ? $params : array();
		$post_id = (int) $request->get_param( 'post_id' );
		$alt     = (string) $request->get_param( 'alt' );
		$format  = (string) $request->get_param( 'format' );

		if ( ! in_array( $format, self::FORMATS, true ) ) {
			$format = 'png';
		}

		$image_id = (string) $request->get_param( 'image_id' );

		if ( '' === $image_id ) {
			$image_id = (string) $request->get_param( 'canvas_id' );
		}

		if ( '' === $image_id ) {
			return new WP_Error( 'ogd_missing_image', __( 'An image is required.', 'ogdynamic' ), array( 'status' => 400 ) );
		}

		$image_type = (int) $request->get_param( 'image_type' );

		if ( ! isset( self::IMAGE_PATHS[ $image_type ] ) ) {
			$image_type = self::IMAGE_TYPE_CANVAS;
		}

		$variant_id   = self::IMAGE_TYPE_CANVAS === $image_type ? (string) $request->get_param( 'variant_id' ) : '';
		$variant_slug = self::IMAGE_TYPE_CANVAS === $image_type ? (string) $request->get_param( 'variant_slug' ) : '';
		$image_name   = sanitize_text_field( (string) $request->get_param( 'image_name' ) );

		if ( '' !== $variant_slug && '' === $variant_id ) {
			return new WP_Error( 'ogd_invalid_variant', __( 'The canvas variant is missing its id.', 'ogdynamic' ), array( 'status' => 400 ) );
		}

		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ogd_forbidden_post', __( 'You are not allowed to attach images to this post.', 'ogdynamic' ), array( 'status' => 403 ) );
		}

		$image = self::resolve_image( $image_type, $image_id, $variant_id, $variant_slug, $image_name );

		if ( is_wp_error( $image ) ) {
			return $image;
		}

		$query_params = $params;

		// The variant's canonical slug from the fetched variant canvas, so a
		// stale slug (renamed since the block saved) still renders the design.
		if ( self::IMAGE_TYPE_CANVAS === $image_type && '' !== $image['variant_slug'] ) {
			$query_params['_variant'] = $image['variant_slug'];
		}

		ksort( $query_params );

		$query = http_build_query( $query_params );

		// Slideshows always serve their animated GIF; formats apply to canvas
		// targets (canvas type and the canvas targets of a rule set). Use the
		// reserved `_format` key: WordPress's HTTP client percent-encodes the
		// brackets in `config[format]`, which the render service then ignores.
		if ( self::IMAGE_TYPE_SLIDESHOW !== $image_type && 'png' !== $format ) {
			$query .= ( '' === $query ? '' : '&' ) . '_format=' . rawurlencode( $format );
		}

		$revision = (string) $image['revision'];

		if ( self::IMAGE_TYPE_CANVAS === $image_type && '' === $image['variant_id'] ) {
			// Unchanged legacy hash for base canvases keeps upload reuse.
			$hash = md5( $image_id . $revision . '?' . $query );
		} elseif ( self::IMAGE_TYPE_CANVAS === $image_type ) {
			$hash = md5( $image_id . '|variant:' . $image['variant_id'] . '|' . $revision . '?' . $query );
		} else {
			$hash = md5( $image_type . ':' . $image_id . '|' . $revision . '?' . $query );
		}

		$existing = self::find_attachment( $hash );

		if ( $existing > 0 ) {
			self::sync_alt( $existing, $alt );

			return rest_ensure_response( array( 'data' => self::attachment_payload( $existing, $image, true ) ) );
		}

		$source_url  = untrailingslashit( OGDYNAMIC_CDN ) . '/' . self::IMAGE_PATHS[ $image_type ] . '/' . rawurlencode( $image_id );
		$source_url .= '' !== $query ? '?' . $query : '';

		$attachment = self::sideload( $source_url, $image, $hash, $post_id );

		if ( is_wp_error( $attachment ) ) {
			return $attachment;
		}

		update_post_meta( $attachment, self::META_HASH, $hash );
		update_post_meta( $attachment, self::META_CANVAS_ID, $image_id );
		update_post_meta( $attachment, self::META_PARAMS, wp_slash( wp_json_encode( $params ) ) );
		update_post_meta( $attachment, self::META_SOURCE_URL, esc_url_raw( $source_url ) );

		self::sync_alt( $attachment, $alt );

		return rest_ensure_response( array( 'data' => self::attachment_payload( $attachment, $image, false ) ) );
	}

	/**
	 * Verifies the selected image is owned/renderable and gathers the metadata
	 * the upload and reuse hash need.
	 *
	 * @param int    $type          SaaS image type.
	 * @param string $id            Image id.
	 * @param string $variant_id    Canvas variant id, if any.
	 * @param string $variant_slug  Canvas variant slug, if any.
	 * @param string $fallback_name Fallback display name.
	 */
	protected static function resolve_image( int $type, string $id, string $variant_id, string $variant_slug, string $fallback_name ) {
		if ( self::IMAGE_TYPE_CANVAS === $type ) {
			$canvas = self::fetch_canvas( $id );

			if ( is_wp_error( $canvas ) ) {
				return $canvas;
			}

			if ( 'public' !== $canvas['status'] ) {
				return new WP_Error( 'ogd_canvas_not_public', __( 'Only public canvases can render images. Set the canvas to public in ogdynamic first.', 'ogdynamic' ), array( 'status' => 400 ) );
			}

			$image = array(
				'id'           => $id,
				'name'         => $canvas['name'],
				'width'        => $canvas['width'],
				'height'       => $canvas['height'],
				'revision'     => $canvas['updated_at'],
				'variant_id'   => '',
				'variant_slug' => '',
			);

			if ( '' !== $variant_id ) {
				$variant = self::fetch_canvas( $variant_id );

				if ( is_wp_error( $variant ) ) {
					return $variant;
				}

				if ( ! isset( $variant['parent_id'] ) || (string) $variant['parent_id'] !== $id ) {
					return new WP_Error( 'ogd_invalid_variant', __( 'The canvas variant does not belong to this canvas.', 'ogdynamic' ), array( 'status' => 400 ) );
				}

				if ( 'public' !== $variant['status'] ) {
					return new WP_Error( 'ogd_canvas_not_public', __( 'Only public canvases can render images. Set the canvas to public in ogdynamic first.', 'ogdynamic' ), array( 'status' => 400 ) );
				}

				$slug = isset( $variant['variant_slug'] ) && is_string( $variant['variant_slug'] ) ? $variant['variant_slug'] : '';

				if ( '' !== $slug ) {
					$variant_slug = $slug;
				}

				if ( '' === $variant_slug ) {
					return new WP_Error( 'ogd_invalid_variant', __( 'The canvas variant is missing its slug.', 'ogdynamic' ), array( 'status' => 400 ) );
				}

				$image['revision']     = $canvas['updated_at'] . '|' . ( isset( $variant['updated_at'] ) ? (string) $variant['updated_at'] : '' );
				$image['variant_id']   = $variant_id;
				$image['variant_slug'] = $variant_slug;

				if ( ! empty( $variant['width'] ) ) {
					$image['width'] = (int) $variant['width'];
				}

				if ( ! empty( $variant['height'] ) ) {
					$image['height'] = (int) $variant['height'];
				}
			}

			return $image;
		}

		// Slideshows and rule sets have no single-resource API endpoint; the
		// fields endpoint authorizes ownership (404/403 otherwise) and gives
		// the payload a cheap revision stamp for upload reuse.
		$fields = self::api_get( self::fields_path( $type, $id ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		return array(
			'id'           => $id,
			'name'         => '' !== $fallback_name ? $fallback_name : __( 'ogdynamic image', 'ogdynamic' ),
			'width'        => 0,
			'height'       => 0,
			'revision'     => md5( (string) wp_json_encode( $fields ) ),
			'variant_id'   => '',
			'variant_slug' => '',
		);
	}

	public static function validate_image_type( $value ): bool {
		return isset( self::IMAGE_PATHS[ (int) $value ] );
	}

	public static function validate_variant_id( $value ): bool {
		return '' === $value || TemplatesController::validate_template_id( $value );
	}

	public static function validate_variant_slug( $value ): bool {
		return '' === $value || ( is_string( $value ) && 1 === preg_match( '/^[a-z0-9](?:[a-z0-9_-]{0,28}[a-z0-9])?$/', $value ) );
	}

	public static function validate_format( $value ): bool {
		return is_string( $value ) && in_array( $value, self::FORMATS, true );
	}

	public static function validate_params( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $key => $item ) {
			if ( ! is_string( $key ) || ! is_scalar( $item ) ) {
				return false;
			}
		}

		return true;
	}

	public static function sanitize_params( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();

		foreach ( $value as $key => $item ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_.\-]{1,64}$/', $key ) || ! is_scalar( $item ) ) {
				continue;
			}

			$item = trim( sanitize_text_field( wp_unslash( (string) $item ) ) );

			if ( '' === $item ) {
				continue;
			}

			$clean[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $item, 0, 2000 ) : substr( $item, 0, 2000 );
		}

		ksort( $clean );

		return $clean;
	}

	private static function fetch_canvas( string $canvas_id ) {
		$payload = self::api_get( 'v1/canvases/' . rawurlencode( $canvas_id ) );

		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		// Single resources come back unwrapped — no `data` envelope.
		$canvas = $payload;

		if ( ! isset( $canvas['id'] ) ) {
			return new WP_Error( 'ogd_canvas_invalid', __( 'Unexpected response from ogdynamic.', 'ogdynamic' ), array( 'status' => 502 ) );
		}

		$fields = array();

		foreach ( is_array( $canvas['override_fields'] ?? null ) ? $canvas['override_fields'] : array() as $field ) {
			if ( ! is_array( $field ) || empty( $field['field'] ) ) {
				continue;
			}

			$fields[] = array(
				'field'   => (string) $field['field'],
				'name'    => isset( $field['name'] ) ? (string) $field['name'] : (string) $field['field'],
				'type'    => isset( $field['type'] ) ? (string) $field['type'] : 'text',
				'default' => isset( $field['default'] ) && is_scalar( $field['default'] ) ? (string) $field['default'] : '',
			);
		}

		return array_merge(
			$canvas,
			array(
				'name'            => isset( $canvas['name'] ) ? (string) $canvas['name'] : '',
				'status'          => isset( $canvas['status'] ) ? (string) $canvas['status'] : '',
				'updated_at'      => isset( $canvas['updated_at'] ) ? (string) $canvas['updated_at'] : '',
				'width'           => isset( $canvas['width'] ) ? (int) $canvas['width'] : 0,
				'height'          => isset( $canvas['height'] ) ? (int) $canvas['height'] : 0,
				'override_fields' => $fields,
			)
		);
	}

	private static function api_get( string $path ) {
		$url = untrailingslashit( OGDYNAMIC_API ) . '/' . ltrim( $path, '/' );

		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$token = OAuth::get_access_token();

			if ( '' === $token ) {
				return new WP_Error( 'ogd_not_connected', __( 'ogdynamic is not connected. Connect your account in the ogdynamic settings.', 'ogdynamic' ), array( 'status' => 403 ) );
			}

			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 15,
					'headers' => array(
						'Accept'        => 'application/json',
						'Authorization' => 'Bearer ' . $token,
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'ogd_api_unreachable', $response->get_error_message(), array( 'status' => 502 ) );
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( 401 === $status && 0 === $attempt ) {
				Settings::delete_transient( 'access_token' );
				continue;
			}

			break;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 401 === $status || 403 === $status ) {
			return new WP_Error( 'ogd_unauthorized', __( 'ogdynamic rejected the request. Reconnect your account in the ogdynamic settings.', 'ogdynamic' ), array( 'status' => 403 ) );
		}

		if ( 404 === $status ) {
			return new WP_Error( 'ogd_canvas_not_found', __( 'Image not found.', 'ogdynamic' ), array( 'status' => 404 ) );
		}

		if ( 422 === $status ) {
			$message = is_array( $body ) && isset( $body['message'] ) ? (string) $body['message'] : __( 'ogdynamic rejected the request.', 'ogdynamic' );

			return new WP_Error( 'ogd_api_invalid', $message, array( 'status' => 400 ) );
		}

		if ( $status < 200 || $status >= 300 || ! is_array( $body ) ) {
			return new WP_Error( 'ogd_api_error', __( 'ogdynamic returned an unexpected response.', 'ogdynamic' ), array( 'status' => 502 ) );
		}

		return $body;
	}

	private static function find_attachment( string $hash ): int {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'name'           => self::attachment_slug( $hash ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$attachment_id = (int) $ids[0];

		if ( get_post_meta( $attachment_id, self::META_HASH, true ) !== $hash || ! wp_get_attachment_url( $attachment_id ) ) {
			return 0;
		}

		return $attachment_id;
	}

	private static function attachment_slug( string $hash ): string {
		return 'ogd-' . $hash;
	}

	private static function sideload( string $source_url, array $image, string $hash, int $post_id ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $source_url, 30 );

		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'ogd_download_failed', $tmp->get_error_message(), array( 'status' => 502 ) );
		}

		$mime = wp_get_image_mime( $tmp );

		if ( ! $mime || ! isset( self::ALLOWED_MIMES[ $mime ] ) ) {
			wp_delete_file( $tmp );

			return new WP_Error( 'ogd_invalid_image', __( 'The render service did not return a valid image.', 'ogdynamic' ), array( 'status' => 502 ) );
		}

		$title = '' !== $image['name'] ? $image['name'] : __( 'ogdynamic image', 'ogdynamic' );
		$slug  = sanitize_title( $title );

		$attachment = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( ( '' !== $slug ? $slug : 'ogdynamic' ) . '-' . substr( $hash, 0, 8 ) . '.' . self::ALLOWED_MIMES[ $mime ] ),
				'tmp_name' => $tmp,
			),
			$post_id,
			$title,
			array(
				'post_name' => self::attachment_slug( $hash ),
			)
		);

		if ( is_wp_error( $attachment ) ) {
			wp_delete_file( $tmp );

			return new WP_Error( 'ogd_sideload_failed', $attachment->get_error_message(), array( 'status' => 500 ) );
		}

		return (int) $attachment;
	}

	private static function sync_alt( int $attachment_id, string $alt ): void {
		$alt = sanitize_text_field( $alt );

		if ( '' === $alt ) {
			delete_post_meta( $attachment_id, '_wp_attachment_image_alt' );

			return;
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
	}

	private static function attachment_payload( int $attachment_id, array $image, bool $reused ): array {
		$meta = wp_get_attachment_metadata( $attachment_id );

		return array(
			'attachment_id' => $attachment_id,
			'url'           => (string) wp_get_attachment_url( $attachment_id ),
			'width'         => is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : $image['width'],
			'height'        => is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : $image['height'],
			'reused'        => $reused,
		);
	}
}
