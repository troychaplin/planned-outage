<?php
/**
 * Settings model for Planned Outage for Block Themes.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single source of truth for plugin options: defaults, per-field sanitizing,
 * whole-payload validation and derived state.
 */
class Pobt_Settings {

	/**
	 * Allowed maintenance modes.
	 */
	const MODES = array( 'disabled', 'enabled', 'scheduled' );

	/**
	 * Allowed Retry-After values in seconds. 0 means pre-launch (indefinite).
	 */
	const RETRY_AFTER_CHOICES = array( 0, 1800, 3600, 7200, 14400, 28800, 43200, 86400 );

	/**
	 * Every option the plugin stores, for cleanup.
	 */
	const ALL_OPTIONS = array(
		'pobt_mode',
		'pobt_retry_after',
		'pobt_allow_bots',
		'pobt_bypass_enabled',
		'pobt_bypass_key',
		'pobt_enabled_at',
		'pobt_schedule_start',
		'pobt_schedule_end',
		'pobt_db_version',
		'pobt_enabled', // Legacy (1.x).
	);

	/**
	 * Scheduled window handler.
	 *
	 * @var Pobt_Schedule
	 */
	private $schedule;

	/**
	 * Constructor.
	 *
	 * @param Pobt_Schedule $schedule Scheduled window handler.
	 */
	public function __construct( Pobt_Schedule $schedule ) {
		$this->schedule = $schedule;
	}

	/**
	 * Returns the schedule handler.
	 *
	 * @return Pobt_Schedule
	 */
	public function schedule() {
		return $this->schedule;
	}

	/**
	 * Registers the user-editable options so defaults and per-field sanitizing
	 * apply to every write path (REST, WP-CLI, abilities, update_option()).
	 *
	 * The pobt_enabled_at and pobt_bypass_key options are internal and are
	 * deliberately not registered: registered options absent from a submitted options.php form
	 * are overwritten with null.
	 */
	public function register() {
		$settings = array(
			'pobt_mode'           => array(
				'type'              => 'string',
				'default'           => 'disabled',
				'sanitize_callback' => array( __CLASS__, 'sanitize_mode' ),
			),
			'pobt_retry_after'    => array(
				'type'              => 'integer',
				'default'           => 3600,
				'sanitize_callback' => array( __CLASS__, 'sanitize_retry_after' ),
			),
			'pobt_allow_bots'     => array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'pobt_bypass_enabled' => array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'pobt_schedule_start' => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => array( 'Pobt_Schedule', 'parse_datetime' ),
			),
			'pobt_schedule_end'   => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => array( 'Pobt_Schedule', 'parse_datetime' ),
			),
		);

		foreach ( $settings as $name => $args ) {
			register_setting( 'pobt_settings', $name, $args );
		}
	}

	/**
	 * Sanitizes a mode value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_mode( $value ) {
		return in_array( $value, self::MODES, true ) ? $value : 'disabled';
	}

	/**
	 * Sanitizes a Retry-After value.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_retry_after( $value ) {
		$value = absint( $value );
		return in_array( $value, self::RETRY_AFTER_CHOICES, true ) ? $value : 3600;
	}

	/**
	 * Current mode.
	 *
	 * @return string
	 */
	public function get_mode() {
		return self::sanitize_mode( get_option( 'pobt_mode', 'disabled' ) );
	}

	/**
	 * Configured Retry-After in seconds (0 = pre-launch).
	 *
	 * @return int
	 */
	public function get_retry_after() {
		return absint( get_option( 'pobt_retry_after', 3600 ) );
	}

	/**
	 * Returns the editable settings.
	 *
	 * @return array
	 */
	public function get_all() {
		return array(
			'mode'           => $this->get_mode(),
			'retry_after'    => $this->get_retry_after(),
			'allow_bots'     => (bool) get_option( 'pobt_allow_bots', false ),
			'bypass_enabled' => (bool) get_option( 'pobt_bypass_enabled', false ),
			'schedule_start' => $this->schedule->get_start(),
			'schedule_end'   => $this->schedule->get_end(),
		);
	}

	/**
	 * Whether maintenance is in effect right now.
	 *
	 * Note: wp_is_maintenance_mode() is intentionally absent — during a core
	 * .maintenance window the request dies in wp_maintenance() before any
	 * plugin code runs.
	 *
	 * @return bool
	 */
	public function is_active() {
		switch ( $this->get_mode() ) {
			case 'enabled':
				return true;
			case 'scheduled':
				return $this->schedule->is_window_active();
			default:
				return false;
		}
	}

	/**
	 * Whether maintenance is active in pre-launch (indefinite) mode.
	 *
	 * Pre-launch only applies to the manual "enabled" mode; a scheduled
	 * window always has a known end.
	 *
	 * @return bool
	 */
	public function is_prelaunch() {
		return 'enabled' === $this->get_mode() && 0 === $this->get_retry_after();
	}

	/**
	 * Retry-After header value for the current request, or 0 for none.
	 *
	 * @return int
	 */
	public function current_retry_after() {
		if ( 'scheduled' === $this->get_mode() ) {
			return max( 60, $this->schedule->seconds_until_end() );
		}
		return $this->get_retry_after();
	}

	/**
	 * Validates and saves a (partial) settings payload.
	 *
	 * Fields omitted from $input keep their current value. All validation
	 * runs before anything is written, so a rejected payload changes nothing.
	 *
	 * @param array $input Keys from get_all(). Schedule values may be
	 *                     timestamps, ISO 8601 strings or site-local strings.
	 * @return array|WP_Error Saved settings, or WP_Error with per-field
	 *                        messages in data['errors'].
	 */
	public function save( array $input ) {
		$current = $this->get_all();
		$errors  = array();
		$next    = $current;

		if ( array_key_exists( 'mode', $input ) ) {
			if ( ! in_array( $input['mode'], self::MODES, true ) ) {
				$errors['mode'] = __( 'Invalid mode.', 'planned-outage' );
			} else {
				$next['mode'] = $input['mode'];
			}
		}

		if ( array_key_exists( 'retry_after', $input ) ) {
			$retry = is_numeric( $input['retry_after'] ) ? (int) $input['retry_after'] : -1;
			if ( ! in_array( $retry, self::RETRY_AFTER_CHOICES, true ) ) {
				$errors['retry_after'] = __( 'Invalid expected duration.', 'planned-outage' );
			} else {
				$next['retry_after'] = $retry;
			}
		}

		foreach ( array( 'allow_bots', 'bypass_enabled' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$next[ $flag ] = rest_sanitize_boolean( $input[ $flag ] );
			}
		}

		foreach ( array( 'schedule_start', 'schedule_end' ) as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$raw    = $input[ $field ];
			$parsed = Pobt_Schedule::parse_datetime( $raw );
			if ( ! $parsed && ! in_array( $raw, array( null, '', 0, '0' ), true ) ) {
				$errors[ $field ] = __( 'Invalid date/time.', 'planned-outage' );
			} else {
				$next[ $field ] = $parsed;
			}
		}

		$errors = array_merge( $errors, $this->validate_schedule( $next, $current ) );

		if ( ! empty( $errors ) ) {
			return new WP_Error(
				'pobt_invalid_settings',
				implode( ' ', $errors ),
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}

		// Write schedule first so mode hooks see the final window.
		update_option( 'pobt_schedule_start', $next['schedule_start'] );
		update_option( 'pobt_schedule_end', $next['schedule_end'] );
		update_option( 'pobt_retry_after', $next['retry_after'] );
		update_option( 'pobt_allow_bots', $next['allow_bots'] );
		update_option( 'pobt_bypass_enabled', $next['bypass_enabled'] );
		update_option( 'pobt_mode', $next['mode'] );

		return $this->get_all();
	}

	/**
	 * Cross-field schedule validation.
	 *
	 * @param array $next    Proposed settings.
	 * @param array $current Current settings.
	 * @return string[] Field => message.
	 */
	private function validate_schedule( array $next, array $current ) {
		$start = $next['schedule_start'];
		$end   = $next['schedule_end'];

		if ( $start && $end && $end <= $start ) {
			return array( 'schedule_end' => __( 'The end time must be after the start time.', 'planned-outage' ) );
		}

		if ( 'scheduled' !== $next['mode'] ) {
			return array();
		}

		if ( ! $start || ! $end ) {
			$field = $start ? 'schedule_end' : 'schedule_start';
			return array( $field => __( 'Scheduled mode needs both a start and an end time.', 'planned-outage' ) );
		}

		// A past window is fine if it is unchanged (kept for status display);
		// a newly entered one must end in the future.
		$unchanged = $start === $current['schedule_start'] && $end === $current['schedule_end'];
		if ( $end <= time() && ! $unchanged ) {
			return array( 'schedule_end' => __( 'The end time is in the past.', 'planned-outage' ) );
		}

		return array();
	}

	/**
	 * Returns the maintenance template that will be rendered, if any.
	 *
	 * @return WP_Block_Template|null
	 */
	public function get_template() {
		$templates = get_block_templates( array( 'slug__in' => array( 'maintenance' ) ) );
		// The result is not guaranteed to be zero-indexed.
		return ! empty( $templates ) ? reset( $templates ) : null;
	}

	/**
	 * Returns the bypass URL, or an empty string when the bypass is off.
	 *
	 * @return string
	 */
	public function get_bypass_url() {
		$key = get_option( 'pobt_bypass_key' );
		if ( ! $key || ! get_option( 'pobt_bypass_enabled', false ) ) {
			return '';
		}
		return add_query_arg( 'pobt_bypass', rawurlencode( $key ), home_url( '/' ) );
	}

	/**
	 * Replaces the bypass key, invalidating previous links.
	 */
	public function regenerate_bypass_key() {
		update_option( 'pobt_bypass_key', wp_generate_password( 32, false ), false );
	}

	/**
	 * Restarts (or clears) manual-maintenance duration tracking.
	 */
	public function reset_tracking() {
		if ( 'enabled' === $this->get_mode() && $this->get_retry_after() > 0 ) {
			update_option( 'pobt_enabled_at', time(), false );
		} else {
			delete_option( 'pobt_enabled_at' );
		}
	}

	/**
	 * Read-only status snapshot for the admin UI, REST and abilities.
	 *
	 * @return array
	 */
	public function get_status() {
		$template = $this->get_template();
		$source   = 'none';

		if ( $template ) {
			if ( 'custom' === $template->source ) {
				$source = 'site-editor';
			} elseif ( 'plugin' === $template->source ) {
				$source = 'plugin';
			} else {
				$source = 'theme';
			}
		}

		return array(
			'active'          => $this->is_active(),
			'prelaunch'       => $this->is_prelaunch(),
			'schedule_status' => $this->schedule->get_status(),
			'enabled_at'      => absint( get_option( 'pobt_enabled_at', 0 ) ),
			'bypass_url'      => $this->get_bypass_url(),
			'template_source' => $source,
			'template_id'     => $template ? $template->id : '',
		);
	}
}
