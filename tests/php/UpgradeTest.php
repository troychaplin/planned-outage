<?php
/**
 * Tests for Pobt_Upgrade.
 *
 * @package Planned_Outage
 */

/**
 * Migrations from 1.x data.
 */
class UpgradeTest extends WP_UnitTestCase {

	public function tear_down() {
		foreach ( Pobt_Settings::ALL_OPTIONS as $option ) {
			delete_option( $option );
		}
		update_option( Pobt_Upgrade::OPTION, Pobt_Upgrade::DB_VERSION );
		parent::tear_down();
	}

	/**
	 * Puts the options back into a 1.x state.
	 *
	 * @param array $options Legacy options to set.
	 */
	private function legacy_state( array $options ) {
		delete_option( 'pobt_mode' );
		delete_option( Pobt_Upgrade::OPTION );
		foreach ( $options as $name => $value ) {
			update_option( $name, $value );
		}
	}

	public function test_enabled_1x_site_stays_in_maintenance() {
		$this->legacy_state(
			array(
				'pobt_enabled'    => 1,
				'pobt_enabled_at' => 12345,
			)
		);

		Pobt_Upgrade::maybe_upgrade();

		$this->assertSame( 'enabled', get_option( 'pobt_mode' ) );
		$this->assertFalse( get_option( 'pobt_enabled' ) );
		$this->assertSame( 12345, (int) get_option( 'pobt_enabled_at' ), 'Duration tracking survives the migration.' );
		$this->assertTrue( Pobt_Plugin::settings()->is_active() );
		$this->assertSame( Pobt_Upgrade::DB_VERSION, (int) get_option( Pobt_Upgrade::OPTION ) );
	}

	public function test_1x_site_with_a_schedule_becomes_scheduled() {
		$this->legacy_state(
			array(
				'pobt_schedule_start' => time() + HOUR_IN_SECONDS,
				'pobt_schedule_end'   => time() + 2 * HOUR_IN_SECONDS,
			)
		);

		Pobt_Upgrade::maybe_upgrade();

		$this->assertSame( 'scheduled', get_option( 'pobt_mode' ) );
	}

	public function test_disabled_1x_site_becomes_disabled() {
		$this->legacy_state( array( 'pobt_enabled' => 0 ) );

		Pobt_Upgrade::maybe_upgrade();

		$this->assertSame( 'disabled', get_option( 'pobt_mode' ) );
	}

	public function test_existing_mode_is_never_overwritten() {
		delete_option( Pobt_Upgrade::OPTION );
		update_option( 'pobt_mode', 'scheduled' );
		update_option( 'pobt_enabled', 1 );

		Pobt_Upgrade::maybe_upgrade();

		$this->assertSame( 'scheduled', get_option( 'pobt_mode' ) );
		$this->assertFalse( get_option( 'pobt_enabled' ) );
	}
}
