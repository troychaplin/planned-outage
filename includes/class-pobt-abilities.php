<?php
/**
 * Abilities API integration.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes maintenance controls as abilities (WordPress 6.9+), so AI agents,
 * MCP clients and automation can inspect and change maintenance state.
 */
class Pobt_Abilities {

	/**
	 * Ability category slug.
	 */
	const CATEGORY = 'planned-outage';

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
	 * Hooks registration when the Abilities API is available.
	 */
	public function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Registers the ability category.
	 */
	public function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Planned Outage', 'planned-outage' ),
				'description' => __( 'Inspect and control site maintenance mode.', 'planned-outage' ),
			)
		);
	}

	/**
	 * Permission check shared by every ability.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Output schema shared by every ability: the current status.
	 *
	 * @return array
	 */
	private function status_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'mode'            => array(
					'type' => 'string',
					'enum' => Pobt_Settings::MODES,
				),
				'active'          => array(
					'type'        => 'boolean',
					'description' => 'Whether logged-out visitors currently see the maintenance page.',
				),
				'prelaunch'       => array( 'type' => 'boolean' ),
				'retry_after'     => array(
					'type'        => 'integer',
					'description' => 'Expected duration in seconds for manual mode; 0 means pre-launch.',
				),
				'schedule_status' => array(
					'type' => 'string',
					'enum' => array( 'none', 'upcoming', 'active', 'past' ),
				),
				'schedule_start'  => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'Window start, ISO 8601 in the site timezone.',
				),
				'schedule_end'    => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'Window end, ISO 8601 in the site timezone.',
				),
				'template_source' => array(
					'type' => 'string',
					'enum' => array( 'none', 'plugin', 'theme', 'site-editor' ),
				),
			),
		);
	}

	/**
	 * Builds the status payload.
	 *
	 * @return array
	 */
	public function status() {
		$settings = $this->settings->get_all();
		$status   = $this->settings->get_status();

		$iso = static function ( $ts ) {
			return $ts ? wp_date( 'c', $ts ) : null;
		};

		return array(
			'mode'            => $settings['mode'],
			'active'          => $status['active'],
			'prelaunch'       => $status['prelaunch'],
			'retry_after'     => $settings['retry_after'],
			'schedule_status' => $status['schedule_status'],
			'schedule_start'  => $iso( $settings['schedule_start'] ),
			'schedule_end'    => $iso( $settings['schedule_end'] ),
			'template_source' => $status['template_source'],
		);
	}

	/**
	 * Saves settings and returns status, or the validation error.
	 *
	 * @param array $input Settings payload for Pobt_Settings::save().
	 * @return array|WP_Error
	 */
	private function save_and_report( array $input ) {
		$result = $this->settings->save( $input );
		return is_wp_error( $result ) ? $result : $this->status();
	}

	/**
	 * Registers the abilities.
	 */
	public function register_abilities() {
		$common = array(
			'category'            => self::CATEGORY,
			'permission_callback' => array( $this, 'can_manage' ),
			'output_schema'       => $this->status_schema(),
		);

		$meta = static function ( $is_readonly, $destructive, $idempotent ) {
			return array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => $is_readonly,
					'destructive' => $destructive,
					'idempotent'  => $idempotent,
				),
			);
		};

		wp_register_ability(
			'planned-outage/get-status',
			array_merge(
				$common,
				array(
					'label'            => __( 'Get maintenance status', 'planned-outage' ),
					'description'      => __( 'Returns the maintenance mode, whether it is active for visitors right now, and any scheduled window.', 'planned-outage' ),
					'execute_callback' => array( $this, 'status' ),
					'meta'             => $meta( true, false, true ),
				)
			)
		);

		wp_register_ability(
			'planned-outage/enable',
			array_merge(
				$common,
				array(
					'label'            => __( 'Enable maintenance mode', 'planned-outage' ),
					'description'      => __( 'Turns maintenance mode on now for all logged-out visitors. Optionally sets the expected duration in seconds (0 = pre-launch, indefinite).', 'planned-outage' ),
					'input_schema'     => array(
						'type'                 => 'object',
						'properties'           => array(
							'retry_after' => array(
								'type' => 'integer',
								'enum' => Pobt_Settings::RETRY_AFTER_CHOICES,
							),
						),
						'additionalProperties' => false,
					),
					'execute_callback' => function ( $input = array() ) {
						$payload = array( 'mode' => 'enabled' );
						if ( isset( $input['retry_after'] ) ) {
							$payload['retry_after'] = $input['retry_after'];
						}
						return $this->save_and_report( $payload );
					},
					'meta'             => $meta( false, false, true ),
				)
			)
		);

		wp_register_ability(
			'planned-outage/disable',
			array_merge(
				$common,
				array(
					'label'            => __( 'Disable maintenance mode', 'planned-outage' ),
					'description'      => __( 'Turns maintenance mode off so the site is live for everyone. Also cancels any scheduled window from taking effect.', 'planned-outage' ),
					'execute_callback' => function () {
						return $this->save_and_report( array( 'mode' => 'disabled' ) );
					},
					'meta'             => $meta( false, false, true ),
				)
			)
		);

		wp_register_ability(
			'planned-outage/schedule',
			array_merge(
				$common,
				array(
					'label'            => __( 'Schedule a maintenance window', 'planned-outage' ),
					'description'      => __( 'Schedules maintenance between a start and end time and switches to scheduled mode. Times are ISO 8601 with an offset, or Y-m-d H:i in the site timezone. The end must be in the future.', 'planned-outage' ),
					'input_schema'     => array(
						'type'                 => 'object',
						'properties'           => array(
							'start' => array( 'type' => 'string' ),
							'end'   => array( 'type' => 'string' ),
						),
						'required'             => array( 'start', 'end' ),
						'additionalProperties' => false,
					),
					'execute_callback' => function ( $input = array() ) {
						return $this->save_and_report(
							array(
								'mode'           => 'scheduled',
								'schedule_start' => isset( $input['start'] ) ? $input['start'] : '',
								'schedule_end'   => isset( $input['end'] ) ? $input['end'] : '',
							)
						);
					},
					'meta'             => $meta( false, false, true ),
				)
			)
		);

		wp_register_ability(
			'planned-outage/clear-schedule',
			array_merge(
				$common,
				array(
					'label'            => __( 'Clear the maintenance schedule', 'planned-outage' ),
					'description'      => __( 'Removes the scheduled window. If the mode was scheduled it becomes disabled.', 'planned-outage' ),
					'execute_callback' => function () {
						$payload = array(
							'schedule_start' => 0,
							'schedule_end'   => 0,
						);
						if ( 'scheduled' === $this->settings->get_mode() ) {
							$payload['mode'] = 'disabled';
						}
						return $this->save_and_report( $payload );
					},
					'meta'             => $meta( false, true, true ),
				)
			)
		);
	}
}
