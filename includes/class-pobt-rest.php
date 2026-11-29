<?php
/**
 * REST API for the settings screen.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes under planned-outage/v1. All require manage_options.
 */
class Pobt_Rest {

	/**
	 * REST namespace.
	 */
	const NAMESPACE_V1 = 'planned-outage/v1';

	/**
	 * Settings model.
	 *
	 * @var Pobt_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Pobt_Settings $settings Settings model.
	 */
	public function __construct( Pobt_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks route registration.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Permission callback shared by every route.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Registers routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->get_settings_args(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/bypass/regenerate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'regenerate_bypass' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/tracking/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset_tracking' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Argument schema for updates. Cross-field rules live in Pobt_Settings::save().
	 *
	 * @return array
	 */
	private function get_settings_args() {
		return array(
			'mode'           => array(
				'type' => 'string',
				'enum' => Pobt_Settings::MODES,
			),
			'retry_after'    => array(
				'type' => 'integer',
				'enum' => Pobt_Settings::RETRY_AFTER_CHOICES,
			),
			'allow_bots'     => array( 'type' => 'boolean' ),
			'bypass_enabled' => array( 'type' => 'boolean' ),
			'schedule_start' => array(
				'description' => __( 'UTC timestamp, ISO 8601 string, or site-local Y-m-d\\TH:i[:s]. Empty or 0 clears it.', 'planned-outage' ),
				'type'        => array( 'integer', 'string' ),
			),
			'schedule_end'   => array(
				'description' => __( 'UTC timestamp, ISO 8601 string, or site-local Y-m-d\\TH:i[:s]. Empty or 0 clears it.', 'planned-outage' ),
				'type'        => array( 'integer', 'string' ),
			),
		);
	}

	/**
	 * Builds the full response: settings plus derived state.
	 *
	 * @return WP_REST_Response
	 */
	private function response() {
		$status   = $this->settings->get_status();
		$edit_url = '';

		if ( $status['template_id'] ) {
			$edit_url = add_query_arg(
				array(
					'p'      => '/wp_template/' . $status['template_id'],
					'canvas' => 'edit',
				),
				admin_url( 'site-editor.php' )
			);
		}

		$schedule = $this->settings->schedule();
		$settings = $this->settings->get_all();

		// Dates are converted to the site timezone here so the client never
		// has to do timezone math.
		$dates = array(
			'schedule_start_local'   => $schedule->format_for_input( $settings['schedule_start'] ),
			'schedule_end_local'     => $schedule->format_for_input( $settings['schedule_end'] ),
			'schedule_start_display' => $schedule->format_for_display( $settings['schedule_start'] ),
			'schedule_end_display'   => $schedule->format_for_display( $settings['schedule_end'] ),
			'enabled_at_display'     => $schedule->format_for_display( $status['enabled_at'] ),
			'timezone'               => wp_timezone_string(),
		);

		return rest_ensure_response(
			array(
				'settings' => $settings,
				'status'   => array_merge(
					$dates,
					$status,
					array(
						'template_edit_url' => $edit_url,
						'detected_caches'   => Pobt_Cache::detect(),
					)
				),
			)
		);
	}

	/**
	 * GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return $this->response();
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$input = array();

		foreach ( array_keys( $this->get_settings_args() ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$input[ $key ] = $request->get_param( $key );
			}
		}

		$result = $this->settings->save( $input );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->response();
	}

	/**
	 * POST /bypass/regenerate.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function regenerate_bypass() {
		if ( ! get_option( 'pobt_bypass_enabled', false ) ) {
			return new WP_Error( 'pobt_bypass_disabled', __( 'The bypass link is not enabled.', 'planned-outage' ), array( 'status' => 409 ) );
		}

		$this->settings->regenerate_bypass_key();

		return $this->response();
	}

	/**
	 * POST /tracking/reset.
	 *
	 * @return WP_REST_Response
	 */
	public function reset_tracking() {
		$this->settings->reset_tracking();

		return $this->response();
	}
}
