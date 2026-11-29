<?php
/**
 * Admin screen, admin bar indicator and notices.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the React settings screen and admin-side indicators.
 */
class Pobt_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE = 'pobt-maintenance';

	/**
	 * Settings model.
	 *
	 * @var Pobt_Settings
	 */
	private $settings;

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Pobt_Settings $settings Settings model.
	 */
	public function __construct( Pobt_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers admin hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_node' ), 100 );
		add_action( 'admin_notices', array( $this, 'duration_warning' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( POBT_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Settings page URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Adds the Settings → Planned Outage page.
	 */
	public function add_menu() {
		$this->hook_suffix = (string) add_options_page(
			__( 'Planned Outage', 'planned-outage' ),
			__( 'Planned Outage', 'planned-outage' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'planned-outage' ) )
		);
		return $links;
	}

	/**
	 * Enqueues the settings app on our page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue( $hook_suffix ) {
		if ( $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$asset_file = POBT_DIR . 'build/settings.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'pobt-settings',
			plugins_url( 'build/settings.js', POBT_FILE ),
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( 'pobt-settings', 'planned-outage' );

		wp_enqueue_style( 'wp-components' );

		if ( file_exists( POBT_DIR . 'build/settings.css' ) ) {
			wp_enqueue_style(
				'pobt-settings',
				plugins_url( 'build/settings.css', POBT_FILE ),
				array( 'wp-components' ),
				$asset['version']
			);
			wp_style_add_data( 'pobt-settings', 'rtl', 'replace' );
		}

		// Preload the initial state so the screen renders without a spinner.
		$preload = array_reduce(
			array( '/' . Pobt_Rest::NAMESPACE_V1 . '/settings' ),
			'rest_preload_api_request',
			array()
		);

		wp_add_inline_script(
			'wp-api-fetch',
			sprintf( 'wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( %s ) );', wp_json_encode( $preload ) ),
			'after'
		);
	}

	/**
	 * Renders the settings page container.
	 */
	public function render_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Planned Outage for Block Themes', 'planned-outage' ); ?></h1>
			<div id="pobt-settings">
				<?php if ( ! file_exists( POBT_DIR . 'build/settings.asset.php' ) ) : ?>
					<div class="notice notice-error inline">
						<p><?php esc_html_e( 'The settings screen has not been built. Run npm install && npm run build in the plugin directory.', 'planned-outage' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Adds the maintenance indicator to the admin bar.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function admin_bar_node( $wp_admin_bar ) {
		$schedule = $this->settings->schedule();
		$mode     = $this->settings->get_mode();
		$title    = '';

		if ( $this->settings->is_active() ) {
			if ( 'scheduled' === $mode ) {
				$title = sprintf(
					/* translators: %s: scheduled window end date/time. */
					__( '🚧 Maintenance Mode Active (until %s)', 'planned-outage' ),
					$schedule->format_for_display( $schedule->get_end() )
				);
			} elseif ( $this->settings->is_prelaunch() ) {
				$title = __( '🚧 Pre-Launch Mode Active', 'planned-outage' );
			} else {
				$title = __( '🚧 Maintenance Mode Active', 'planned-outage' );
			}
		} elseif ( 'scheduled' === $mode && Pobt_Schedule::STATUS_UPCOMING === $schedule->get_status() ) {
			$title = sprintf(
				/* translators: %s: scheduled window start date/time. */
				__( '🕒 Maintenance scheduled for %s', 'planned-outage' ),
				$schedule->format_for_display( $schedule->get_start() )
			);
		}

		if ( '' === $title ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'pobt-notice',
				'title' => esc_html( $title ),
				'href'  => current_user_can( 'manage_options' ) ? self::page_url() : false,
			)
		);
	}

	/**
	 * Warns when manual maintenance has been on for a long time.
	 */
	public function duration_warning() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( 'enabled' !== $this->settings->get_mode() || $this->settings->is_prelaunch() ) {
			return;
		}

		$enabled_at = absint( get_option( 'pobt_enabled_at', 0 ) );

		if ( ! $enabled_at ) {
			return;
		}

		/**
		 * Filters how many days of maintenance trigger the admin warning.
		 *
		 * @param int $days Threshold in days. Default 3.
		 */
		$threshold   = max( 1, (int) apply_filters( 'pobt_duration_warning_days', 3 ) );
		$days_active = (int) floor( ( time() - $enabled_at ) / DAY_IN_SECONDS );

		if ( $days_active < $threshold ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Maintenance Mode Warning:', 'planned-outage' ); ?></strong>
				<?php
				printf(
					/* translators: %d: number of days maintenance mode has been active. */
					esc_html( _n( 'Your site has been in maintenance mode for %d day.', 'Your site has been in maintenance mode for %d days.', $days_active, 'planned-outage' ) ),
					absint( $days_active )
				);
				echo ' ';
				if ( ! get_option( 'pobt_allow_bots', false ) ) {
					printf(
						/* translators: %s: settings page URL. */
						wp_kses( __( 'Consider <a href="%s">enabling search engine access</a> to protect your SEO.', 'planned-outage' ), array( 'a' => array( 'href' => array() ) ) ),
						esc_url( self::page_url() )
					);
				} else {
					esc_html_e( 'Extended maintenance periods can still affect your search rankings.', 'planned-outage' );
				}
				?>
			</p>
		</div>
		<?php
	}
}
