<?php
/**
 * Plugin wiring for Planned Outage for Block Themes.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the services and registers their hooks.
 */
class Pobt_Plugin {

	/**
	 * Registered template name for the bundled default template.
	 */
	const TEMPLATE_NAME = 'planned-outage//maintenance';

	/**
	 * Settings model, shared by every service.
	 *
	 * @var Pobt_Settings|null
	 */
	private static $settings = null;

	/**
	 * Boots the plugin. Hooked to plugins_loaded.
	 */
	public static function boot() {
		Pobt_Upgrade::maybe_upgrade();

		$settings       = new Pobt_Settings( new Pobt_Schedule() );
		self::$settings = $settings;

		add_action( 'init', array( $settings, 'register' ) );
		add_action( 'init', array( __CLASS__, 'register_template' ) );
		add_action( 'pobt_flush_caches_event', array( 'Pobt_Cache', 'flush' ) );

		( new Pobt_Option_Hooks( $settings ) )->register();
		( new Pobt_Frontend( $settings, new Pobt_Bots() ) )->register();
		( new Pobt_Rest( $settings ) )->register();
		( new Pobt_Abilities( $settings ) )->register();
		( new Pobt_Admin( $settings ) )->register();
	}

	/**
	 * Returns the shared settings model.
	 *
	 * @return Pobt_Settings|null
	 */
	public static function settings() {
		return self::$settings;
	}

	/**
	 * Registers the bundled default maintenance template.
	 *
	 * A theme's templates/maintenance.html or a Site Editor copy takes
	 * precedence; this only guarantees there is always something to show.
	 */
	public static function register_template() {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		$path = POBT_DIR . 'templates/maintenance.html';
		if ( ! file_exists( $path ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$content = (string) file_get_contents( $path );

		// Translate the default copy.
		$content = str_replace(
			array( 'We&rsquo;ll be right back', 'We&rsquo;re doing some planned maintenance. Please check back soon.' ),
			array(
				esc_html__( 'We’ll be right back', 'planned-outage' ),
				esc_html__( 'We’re doing some planned maintenance. Please check back soon.', 'planned-outage' ),
			),
			$content
		);

		register_block_template(
			self::TEMPLATE_NAME,
			array(
				'title'       => __( 'Maintenance', 'planned-outage' ),
				'description' => __( 'Shown to logged-out visitors while Planned Outage maintenance mode is active.', 'planned-outage' ),
				'content'     => $content,
				'plugin'      => 'planned-outage',
			)
		);
	}

	/**
	 * Deactivation: take the site out of maintenance and clear cron.
	 *
	 * Configuration (schedule, bypass key, preferences) is kept so
	 * reactivating restores it; only the mode is reset.
	 */
	public static function deactivate() {
		delete_option( 'pobt_mode' );
		delete_option( 'pobt_enabled_at' );
		wp_clear_scheduled_hook( 'pobt_flush_caches_event' );
		Pobt_Cache::flush();
	}

	/**
	 * Uninstall: remove everything.
	 */
	public static function uninstall() {
		foreach ( Pobt_Settings::ALL_OPTIONS as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( 'pobt_flush_caches_event' );
	}
}
