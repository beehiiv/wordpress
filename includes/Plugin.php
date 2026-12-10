<?php
/**
 * Top-level plugin bootstrap.
 *
 * @package beehiiv
 */

namespace Beehiiv;

defined( 'ABSPATH' ) || exit;

/**
 * Wires up the plugin's feature modules.
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Register core hooks and bootstrap feature modules.
	 *
	 * Runs on `plugins_loaded` from the main plugin file.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function init(): void {

		Frontend\Assets::init();
		Admin\Assets::init();
		Newsletter\NewsletterPostType::init();
		Newsletter\Sender::init();
		Editor\NewsletterOnlyHtml::init();
		Newsletter\PostRoundup::init();
		Advertisement\Sync::init();
		OAuth\Config::register_hooks();
		OAuth\AdminActions::init();
		OAuth\CallbackHandler::init();

		add_action( 'init', [ Blocks\Registry::class, 'register_category' ] );
		add_action( 'init', [ Blocks\Registry::class, 'register_blocks' ] );
		add_action( 'init', [ Editor\PostSettings::class, 'register_meta' ] );
		add_action( 'enqueue_block_editor_assets', [ Editor\PostSettings::class, 'enqueue_assets' ] );
		add_action( 'enqueue_block_assets', [ Editor\PostSettings::class, 'enqueue_canvas_styles' ] );
		add_action( 'admin_menu', [ Admin\Menu::class, 'register' ], 5 );
		add_action( 'admin_menu', [ Admin\Menu::class, 'prune_for_non_administrators' ], 11 );
		add_action( 'admin_menu', [ OAuth\CallbackHandler::class, 'register_page' ] );
		add_action( 'admin_init', [ self::class, 'bootstrap_admin_features' ] );
		add_action( 'rest_api_init', [ REST\PostTemplatesController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ REST\PublicationsController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ REST\AdvertisementOpportunitiesController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ REST\TestSendController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ REST\PostRoundupController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ REST\EmailPreviewController::class, 'register_routes' ] );
	}

	/**
	 * Initializes admin feature hooks during `admin_init`.
	 *
	 * @since 1.0.0
	 */
	public static function bootstrap_admin_features(): void {
		Admin\SettingsPage::init();
	}
}
