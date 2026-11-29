<?php
/**
 * Side effects of option changes.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reacts to option writes from any source — settings page, REST, WP-CLI or
 * abilities — so derived state (duration tracking, bypass key, cache purges,
 * cron events) never depends on which screen made the change.
 */
class Pobt_Option_Hooks {

	/**
	 * Settings model.
	 *
	 * @var Pobt_Settings
	 */
	private $settings;

	/**
	 * Whether a cron reschedule is already queued for this request.
	 *
	 * @var bool
	 */
	private $reschedule_queued = false;

	/**
	 * Constructor.
	 *
	 * @param Pobt_Settings $settings Settings model.
	 */
	public function __construct( Pobt_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers option hooks.
	 */
	public function register() {
		add_action( 'add_option_pobt_mode', array( $this, 'on_mode_added' ), 10, 2 );
		add_action( 'update_option_pobt_mode', array( $this, 'on_mode_updated' ), 10, 2 );

		add_action( 'add_option_pobt_retry_after', array( $this, 'on_retry_after_change' ) );
		add_action( 'update_option_pobt_retry_after', array( $this, 'on_retry_after_change' ) );

		foreach ( array( 'pobt_schedule_start', 'pobt_schedule_end' ) as $option ) {
			add_action( "add_option_{$option}", array( $this, 'on_schedule_change' ) );
			add_action( "update_option_{$option}", array( $this, 'on_schedule_change' ) );
		}

		add_action( 'add_option_pobt_bypass_enabled', array( $this, 'on_bypass_added' ), 10, 2 );
		add_action( 'update_option_pobt_bypass_enabled', array( $this, 'on_bypass_updated' ), 10, 2 );

		add_action( 'add_option_pobt_allow_bots', array( 'Pobt_Cache', 'queue_flush' ) );
		add_action( 'update_option_pobt_allow_bots', array( 'Pobt_Cache', 'queue_flush' ) );
	}

	/**
	 * Handles pobt_mode being created.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public function on_mode_added( $option, $value ) {
		$this->on_mode_updated( 'disabled', $value );
	}

	/**
	 * Handles pobt_mode changing.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public function on_mode_updated( $old_value, $value ) {
		if ( 'enabled' === $value && 'enabled' !== $old_value ) {
			$this->start_tracking();
		} elseif ( 'enabled' !== $value ) {
			delete_option( 'pobt_enabled_at' );
		}

		Pobt_Cache::queue_flush();
		$this->queue_reschedule();
	}

	/**
	 * Handles pobt_retry_after changing.
	 */
	public function on_retry_after_change() {
		if ( 0 === $this->settings->get_retry_after() ) {
			// Pre-launch is indefinite; duration warnings do not apply.
			delete_option( 'pobt_enabled_at' );
		} elseif ( 'enabled' === $this->settings->get_mode() && ! get_option( 'pobt_enabled_at' ) ) {
			$this->start_tracking();
		}

		Pobt_Cache::queue_flush();
	}

	/**
	 * Handles a schedule boundary changing.
	 */
	public function on_schedule_change() {
		if ( 'scheduled' === $this->settings->get_mode() ) {
			Pobt_Cache::queue_flush();
		}
		$this->queue_reschedule();
	}

	/**
	 * Handles pobt_bypass_enabled being created.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public function on_bypass_added( $option, $value ) {
		$this->on_bypass_updated( false, $value );
	}

	/**
	 * Creates or removes the bypass key to match pobt_bypass_enabled.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public function on_bypass_updated( $old_value, $value ) {
		if ( rest_sanitize_boolean( $value ) ) {
			if ( ! get_option( 'pobt_bypass_key' ) ) {
				$this->settings->regenerate_bypass_key();
			}
		} else {
			delete_option( 'pobt_bypass_key' );
		}

		Pobt_Cache::queue_flush();
	}

	/**
	 * Records when manual maintenance started (skipped for pre-launch).
	 *
	 * An existing timestamp is kept: leaving enabled mode always clears it,
	 * so one that exists here was carried over deliberately (e.g. by the
	 * 1.x migration).
	 */
	private function start_tracking() {
		if ( $this->settings->get_retry_after() > 0 && ! get_option( 'pobt_enabled_at' ) ) {
			update_option( 'pobt_enabled_at', time(), false );
		}
	}

	/**
	 * Queues one cron reschedule for the end of the request, after all
	 * options in the save have been written.
	 */
	private function queue_reschedule() {
		if ( $this->reschedule_queued ) {
			return;
		}
		$this->reschedule_queued = true;
		add_action( 'shutdown', array( $this->settings->schedule(), 'reschedule_flush_events' ) );
	}
}
