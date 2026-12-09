<?php
/**
 * Beehiiv post-level editor settings.
 *
 * @package beehiiv
 */

namespace Beehiiv\Editor;

use Beehiiv\Admin\Options;
use Beehiiv\API\Resources\Workspace;
use Beehiiv\Config;
use Beehiiv\Connection\Manager;
use Beehiiv\Newsletter\ContentTypes;
use Beehiiv\Newsletter\PublicationResolver;
use Beehiiv\Newsletter\SupportedBlocks;
use Beehiiv\OAuth\Config as OAuthConfig;

defined( 'ABSPATH' ) || exit;

/**
 * Registers post meta and enqueues the beehiiv plugin sidebar for the supported
 * content types ({@see ContentTypes}).
 *
 * @since 1.0.0
 */
final class PostSettings {

	/**
	 * Webpack entry name for the post settings editor plugin.
	 */
	private const BUILD_ENTRY = 'post-settings';

	/**
	 * Script handle for the post settings sidebar (`build/post-settings.js`).
	 */
	private const SCRIPT_HANDLE = 'beehiiv-post-settings';

	/**
	 * Style handle for the post settings sidebar (`build/post-settings.css`).
	 */
	private const STYLE_HANDLE = 'beehiiv-post-settings';

	/**
	 * Post meta keys registered for the block editor (REST-visible).
	 *
	 * @var array<string, array{type: string, default: bool|string, readonly?: bool, sanitize?: callable-string}>
	 */
	private const META_KEYS = [
		Meta::SEND_TO_NEWSLETTER             => [
			'type'    => 'boolean',
			'default' => false,
		],
		Meta::SEND_TO_NEWSLETTER_DATE        => [
			'type'    => 'string',
			'default' => '',
		],
		Meta::SEND_TO_NEWSLETTER_SNIPPET     => [
			'type'    => 'boolean',
			'default' => false,
		],
		Meta::BEEHIIV_POST_TEMPLATE_ID       => [
			'type'    => 'string',
			'default' => '',
		],
		Meta::BEEHIIV_PUBLICATION_ID         => [
			'type'    => 'string',
			'default' => '',
		],
		Meta::BEEHIIV_POST_ID                => [
			'type'     => 'string',
			'default'  => '',
			'readonly' => true,
		],
		Meta::BEEHIIV_SCHEDULED_AT           => [
			'type'     => 'string',
			'default'  => '',
			'readonly' => true,
		],
		Meta::BEEHIIV_POST_STATE             => [
			'type'     => 'string',
			'default'  => '',
			'readonly' => true,
		],
		Meta::NEWSLETTER_ERROR               => [
			'type'     => 'string',
			'default'  => '',
			'readonly' => true,
		],
		Meta::NEWSLETTER_ERROR_TYPE          => [
			'type'     => 'string',
			'default'  => '',
			'readonly' => true,
		],
		Meta::NEWSLETTER_TITLE               => [
			'type'     => 'string',
			'default'  => '',
			'sanitize' => 'sanitize_text_field',
		],
		Meta::NEWSLETTER_SUBTITLE            => [
			'type'     => 'string',
			'default'  => '',
			'sanitize' => 'sanitize_text_field',
		],
		Meta::NEWSLETTER_SHOW_TITLE_IN_EMAIL => [
			'type'    => 'boolean',
			'default' => false,
		],
	];

	/**
	 * Expose beehiiv post meta to the REST API so the block editor can read
	 * and write it.
	 *
	 * @since 1.0.0
	 */
	public static function register_meta(): void {
		foreach ( ContentTypes::supported() as $post_type ) {
			add_filter( 'rest_prepare_' . $post_type, [ self::class, 'prepare_rest_post' ], 10, 3 );
		}

		add_filter( 'rest_request_before_callbacks', [ self::class, 'drop_readonly_meta_from_request' ], 10, 3 );

		foreach ( ContentTypes::supported() as $post_type ) {
			self::register_post_type_meta( $post_type );
		}
	}

	/**
	 * Register every beehiiv meta key for one supported post type.
	 *
	 * @param string $post_type Post type name.
	 * @return void
	 * @since x.x.x
	 */
	private static function register_post_type_meta( string $post_type ): void {
		foreach ( self::META_KEYS as $key => $config ) {
			if ( Meta::SEND_TO_NEWSLETTER === $key ) {
				$config['default'] = ContentTypes::send_default( $post_type );
			}

			$show_in_rest = true;

			if ( ! empty( $config['readonly'] ) ) {
				$show_in_rest = [
					'schema' => [
						'type'     => $config['type'],
						'default'  => $config['default'],
						'readonly' => true,
					],
				];
			}

			$args = [
				'show_in_rest'  => $show_in_rest,
				'single'        => true,
				'type'          => $config['type'],
				'default'       => $config['default'],
				'auth_callback' => [ self::class, 'authorize_meta' ],
			];

			if ( ! empty( $config['sanitize'] ) ) {
				$args['sanitize_callback'] = $config['sanitize'];
			}

			register_post_meta( $post_type, $key, $args );
		}
	}

	/**
	 * Whether the current user may read or write a beehiiv post meta key.
	 *
	 * Readonly keys are never writable via REST. Newsletter send settings and
	 * the post's publication and newsletter wording require `publish_posts`; other
	 * keys allow `edit_posts`.
	 *
	 * @param bool   $allowed   Whether the user can add or edit the meta key.
	 * @param string $meta_key  Meta key.
	 * @param int    $post_id   Post ID.
	 * @return bool
	 * @since 1.0.0
	 */
	public static function authorize_meta( $allowed, $meta_key, $post_id ) {
		if ( ! empty( self::META_KEYS[ $meta_key ]['readonly'] ) ) {
			return false;
		}

		$writable_keys = [
			Meta::SEND_TO_NEWSLETTER,
			Meta::SEND_TO_NEWSLETTER_DATE,
			Meta::SEND_TO_NEWSLETTER_SNIPPET,
			Meta::BEEHIIV_PUBLICATION_ID,
			Meta::NEWSLETTER_TITLE,
			Meta::NEWSLETTER_SUBTITLE,
			Meta::NEWSLETTER_SHOW_TITLE_IN_EMAIL,
		];

		if ( in_array( $meta_key, $writable_keys, true ) ) {
			return current_user_can( 'publish_posts', (int) $post_id );
		}

		return current_user_can( 'edit_posts', (int) $post_id );
	}

	/**
	 * Enqueue post-settings styles inside the iframed editor canvas.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue_canvas_styles(): void {
		if ( ! is_admin() ) {
			return;
		}

		if ( ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ! ContentTypes::is_supported( $screen->post_type ) ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );
		self::enqueue_build_style();
	}

	/**
	 * Enqueue the compiled editor plugin only on supported edit screens.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue_assets(): void {
		if ( ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ! ContentTypes::is_supported( $screen->post_type ) ) {
			return;
		}

		$asset_path = BEEHIIV_BUILD_DIR . self::BUILD_ENTRY . '.asset.php';
		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			BEEHIIV_BUILD_URL . self::BUILD_ENTRY . '.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations( self::SCRIPT_HANDLE, 'beehiiv' );

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'beehiivPostSettings',
			self::get_editor_config()
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'beehiivBlockSupport',
			SupportedBlocks::get_editor_config()
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'beehiivPostSettings',
			self::get_editor_config()
		);

		self::enqueue_build_style( $asset['version'] );
	}

	/**
	 * Enqueue the compiled post-settings stylesheet.
	 *
	 * @param string|null $version Asset version; resolved from the build file when omitted.
	 * @return void
	 * @since 1.0.0
	 */
	private static function enqueue_build_style( ?string $version = null ): void {
		$style_path = BEEHIIV_BUILD_DIR . self::BUILD_ENTRY . '.css';
		if ( ! file_exists( $style_path ) ) {
			return;
		}

		if ( null === $version ) {
			$asset_path = BEEHIIV_BUILD_DIR . self::BUILD_ENTRY . '.asset.php';
			$version    = file_exists( $asset_path )
				? (string) ( require $asset_path )['version']
				: false;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			BEEHIIV_BUILD_URL . self::BUILD_ENTRY . '.css',
			[ 'dashicons' ],
			$version
		);
	}

	/**
	 * Drop readonly beehiiv meta from a post REST request before it is applied.
	 *
	 * The block editor sends the whole meta object on save, readonly keys included.
	 * Core only skips the meta capability check when a value is unchanged, so a
	 * stale readonly value (for example an empty beehiiv post ID while the server
	 * already holds one) would fail the entire save. Readonly keys are never
	 * written from REST, so they are removed and the rest of the save proceeds.
	 *
	 * @param \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed $response Result to send to the client.
	 * @param array                                               $handler  Route handler.
	 * @param \WP_REST_Request                                    $request  Request object.
	 * @return \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed
	 * @since 1.1.0
	 */
	public static function drop_readonly_meta_from_request( $response, $handler, $request ) {
		if ( ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		if ( ! preg_match( ContentTypes::rest_route_pattern(), $request->get_route() ) ) {
			return $response;
		}

		$meta = $request->get_param( 'meta' );

		if ( ! is_array( $meta ) ) {
			return $response;
		}

		foreach ( self::META_KEYS as $key => $config ) {
			if ( ! empty( $config['readonly'] ) ) {
				unset( $meta[ $key ] );
			}
		}

		$request->set_param( 'meta', $meta );

		return $response;
	}

	/**
	 * Ensure beehiiv meta in REST responses reflects the database after save.
	 *
	 * Newsletter send runs on `rest_after_insert_post` and may update meta after the
	 * request payload is applied; refresh those keys so the block editor clears errors
	 * and shows a successful send on retry.
	 *
	 * @param \WP_REST_Response $response Response object.
	 * @param \WP_Post          $post     Post object.
	 * @param \WP_REST_Request  $request  Request object.
	 * @return \WP_REST_Response
	 * @since 1.0.0
	 */
	public static function prepare_rest_post( $response, $post, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
			return $response;
		}

		if ( ! ContentTypes::is_supported( $post->post_type ) || 'edit' !== $request->get_param( 'context' ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! isset( $data['meta'] ) || ! is_array( $data['meta'] ) ) {
			return $response;
		}

		foreach (
			[
				Meta::BEEHIIV_POST_ID,
				Meta::BEEHIIV_SCHEDULED_AT,
				Meta::BEEHIIV_PUBLICATION_ID,
				Meta::BEEHIIV_POST_STATE,
				Meta::SEND_TO_NEWSLETTER,
				Meta::NEWSLETTER_ERROR,
				Meta::NEWSLETTER_ERROR_TYPE,
			] as $meta_key
		) {
			$value = get_post_meta( $post->ID, $meta_key, true );

			if ( ! is_scalar( $value ) ) {
				$value = '';
			}

			$data['meta'][ $meta_key ] = (string) $value;
		}

		$data['meta'][ Meta::SEND_TO_NEWSLETTER ] = rest_sanitize_boolean(
			$data['meta'][ Meta::SEND_TO_NEWSLETTER ]
		);

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Data exposed to the block editor script.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private static function get_editor_config(): array {
		$settings        = Options::get();
		$is_connected    = Manager::is_connected();
		$can_write_posts = $is_connected && Workspace::can_write_posts();
		$default_pub_id  = PublicationResolver::get_default_publication_id();

		return [
			'isConnected'           => $is_connected,
			'canWritePosts'         => $can_write_posts,
			'appUrl'                => OAuthConfig::get_oauth_base_url(),
			'settingsUrl'           => admin_url( 'admin.php?page=' . Config::PLUGIN_SLUG ),
			'pricingUrl'            => Config::PRICING_URL,
			'hasPublication'        => '' !== trim( (string) ( $settings['publication_id'] ?? '' ) ),
			'hasPostTemplate'       => '' !== trim( (string) ( $settings['post_template_id'] ?? '' ) ),
			'publicationId'         => trim( (string) ( $settings['publication_id'] ?? '' ) ),
			'defaultPostTemplateId' => trim( (string) ( $settings['post_template_id'] ?? '' ) ),
			'gateFormId'            => Options::get_gate_settings()['form_id'],
			'requireTemplateChoice' => ! empty( $settings['require_template_choice'] ),
			'canPublishPosts'       => current_user_can( 'publish_posts' ),
			'supportedPostTypes'    => ContentTypes::supported(),
			'newsletterPostType'    => ContentTypes::NEWSLETTER,
			'defaultPublicationId'  => $default_pub_id,
			'publications'          => $is_connected ? PublicationResolver::get_editor_publications() : [],
		];
	}
}
