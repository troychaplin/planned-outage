<?php
/**
 * Tests for Pobt_Option_Hooks.
 *
 * @package Planned_Outage
 */

/**
 * Derived state follows option writes from any source.
 */
class OptionHooksTest extends WP_UnitTestCase {

	public function tear_down() {
		foreach ( Pobt_Settings::ALL_OPTIONS as $option ) {
			if ( 'pobt_db_version' !== $option ) {
				delete_option( $option );
			}
		}
		parent::tear_down();
	}

	public function test_enabling_starts_duration_tracking() {
		update_option( 'pobt_retry_after', 3600 );
		update_option( 'pobt_mode', 'enabled' );

		$this->assertEqualsWithDelta( time(), (int) get_option( 'pobt_enabled_at' ), 2 );
	}

	public function test_prelaunch_does_not_track_duration() {
		update_option( 'pobt_retry_after', 0 );
		update_option( 'pobt_mode', 'enabled' );

		$this->assertFalse( get_option( 'pobt_enabled_at' ) );
	}

	public function test_switching_to_prelaunch_clears_tracking() {
		update_option( 'pobt_retry_after', 3600 );
		update_option( 'pobt_mode', 'enabled' );
		update_option( 'pobt_retry_after', 0 );

		$this->assertFalse( get_option( 'pobt_enabled_at' ) );
	}

	public function test_disabling_clears_tracking() {
		update_option( 'pobt_retry_after', 3600 );
		update_option( 'pobt_mode', 'enabled' );
		update_option( 'pobt_mode', 'disabled' );

		$this->assertFalse( get_option( 'pobt_enabled_at' ) );
	}

	/**
	 * Regression: in 1.x every settings save reset the timer, because
	 * options.php nulls registered options that are missing from the form.
	 */
	public function test_saving_other_settings_keeps_the_tracking_timestamp() {
		update_option( 'pobt_retry_after', 3600 );
		update_option( 'pobt_mode', 'enabled' );
		update_option( 'pobt_enabled_at', 1000 );

		Pobt_Plugin::settings()->save(
			array(
				'allow_bots'     => true,
				'bypass_enabled' => true,
				'retry_after'    => 7200,
			)
		);

		$this->assertSame( 1000, (int) get_option( 'pobt_enabled_at' ) );
		$this->assertArrayNotHasKey( 'pobt_enabled_at', get_registered_settings(), 'Internal options must not be registered settings.' );
		$this->assertArrayNotHasKey( 'pobt_bypass_key', get_registered_settings() );
	}

	public function test_bypass_toggle_manages_the_key() {
		update_option( 'pobt_bypass_enabled', true );
		$key = get_option( 'pobt_bypass_key' );
		$this->assertSame( 32, strlen( $key ) );

		update_option( 'pobt_bypass_enabled', false );
		$this->assertFalse( get_option( 'pobt_bypass_key' ) );
	}

	public function test_regenerating_replaces_the_key() {
		update_option( 'pobt_bypass_enabled', true );
		$old = get_option( 'pobt_bypass_key' );

		Pobt_Plugin::settings()->regenerate_bypass_key();

		$this->assertNotSame( $old, get_option( 'pobt_bypass_key' ) );
	}

	public function test_cache_flush_is_queued_once_per_request() {
		$flushes = 0;
		$counter = static function () use ( &$flushes ) {
			++$flushes;
		};
		add_action( 'pobt_flush_caches', $counter );

		// Start from a clean queue regardless of earlier tests.
		$queued = new ReflectionProperty( 'Pobt_Cache', 'flush_queued' );
		$queued->setAccessible( true );
		$queued->setValue( null, false );

		Pobt_Plugin::settings()->save(
			array(
				'mode'        => 'enabled',
				'retry_after' => 7200,
				'allow_bots'  => true,
			)
		);
		// Run the queued shutdown callback directly; firing the whole
		// shutdown action would also run core's output-buffer flushing.
		$this->assertNotFalse( has_action( 'shutdown', array( 'Pobt_Cache', 'flush' ) ) );
		Pobt_Cache::flush();
		$this->assertFalse( has_action( 'shutdown', array( 'Pobt_Cache', 'flush' ) ), 'Flushing dequeues itself.' );

		remove_action( 'pobt_flush_caches', $counter );
		$this->assertSame( 1, $flushes, 'Several option changes in one save purge caches exactly once.' );
	}
}
