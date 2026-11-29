<?php
/**
 * Tests for Pobt_Settings.
 *
 * @package Planned_Outage
 */

/**
 * Validation and derived state.
 */
class SettingsTest extends WP_UnitTestCase {

	/**
	 * Settings model under test.
	 *
	 * @var Pobt_Settings
	 */
	private $settings;

	public function set_up() {
		parent::set_up();
		$this->settings = Pobt_Plugin::settings();
	}

	public function tear_down() {
		foreach ( Pobt_Settings::ALL_OPTIONS as $option ) {
			if ( 'pobt_db_version' !== $option ) {
				delete_option( $option );
			}
		}
		parent::tear_down();
	}

	public function test_defaults() {
		$this->assertSame(
			array(
				'mode'           => 'disabled',
				'retry_after'    => 3600,
				'allow_bots'     => false,
				'bypass_enabled' => false,
				'schedule_start' => 0,
				'schedule_end'   => 0,
			),
			$this->settings->get_all()
		);
		$this->assertFalse( $this->settings->is_active() );
	}

	public function test_partial_save_keeps_other_fields() {
		$this->settings->save( array( 'retry_after' => 7200 ) );
		$this->settings->save( array( 'allow_bots' => true ) );

		$all = $this->settings->get_all();
		$this->assertSame( 7200, $all['retry_after'] );
		$this->assertTrue( $all['allow_bots'] );
	}

	public function test_rejects_unknown_mode_and_retry_after() {
		$result = $this->settings->save(
			array(
				'mode'        => 'sometimes',
				'retry_after' => 42,
			)
		);

		$this->assertWPError( $result );
		$errors = $result->get_error_data()['errors'];
		$this->assertArrayHasKey( 'mode', $errors );
		$this->assertArrayHasKey( 'retry_after', $errors );
	}

	public function test_rejected_payload_writes_nothing() {
		$result = $this->settings->save(
			array(
				'retry_after'    => 7200,
				'mode'           => 'scheduled',
				'schedule_start' => time() + HOUR_IN_SECONDS,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 3600, $this->settings->get_retry_after(), 'Valid fields in a rejected payload are not saved.' );
		$this->assertSame( 'disabled', $this->settings->get_mode() );
	}

	public function test_scheduled_mode_requires_both_times() {
		$result = $this->settings->save(
			array(
				'mode'         => 'scheduled',
				'schedule_end' => time() + HOUR_IN_SECONDS,
			)
		);

		$this->assertWPError( $result );
		$this->assertArrayHasKey( 'schedule_start', $result->get_error_data()['errors'] );
	}

	public function test_end_must_follow_start() {
		$result = $this->settings->save(
			array(
				'mode'           => 'scheduled',
				'schedule_start' => time() + 2 * HOUR_IN_SECONDS,
				'schedule_end'   => time() + HOUR_IN_SECONDS,
			)
		);

		$this->assertWPError( $result );
		$this->assertArrayHasKey( 'schedule_end', $result->get_error_data()['errors'] );
	}

	public function test_new_window_must_end_in_the_future() {
		$result = $this->settings->save(
			array(
				'mode'           => 'scheduled',
				'schedule_start' => time() - 2 * HOUR_IN_SECONDS,
				'schedule_end'   => time() - HOUR_IN_SECONDS,
			)
		);

		$this->assertWPError( $result );
	}

	public function test_unchanged_past_window_can_be_resaved() {
		update_option( 'pobt_schedule_start', time() - 2 * HOUR_IN_SECONDS );
		update_option( 'pobt_schedule_end', time() - HOUR_IN_SECONDS );
		update_option( 'pobt_mode', 'scheduled' );

		$result = $this->settings->save( array( 'allow_bots' => true ) );

		$this->assertIsArray( $result );
		$this->assertSame( Pobt_Schedule::STATUS_PAST, $this->settings->schedule()->get_status() );
	}

	public function test_accepts_site_local_and_iso_strings() {
		$result = $this->settings->save(
			array(
				'mode'           => 'scheduled',
				'schedule_start' => '2099-01-01T10:00',
				'schedule_end'   => '2099-01-01T12:00:00Z',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 2 * HOUR_IN_SECONDS, $result['schedule_end'] - $result['schedule_start'] );
	}

	public function test_invalid_date_string_is_a_field_error() {
		$result = $this->settings->save( array( 'schedule_start' => 'next tuesday' ) );

		$this->assertWPError( $result );
		$this->assertArrayHasKey( 'schedule_start', $result->get_error_data()['errors'] );
	}

	public function test_active_and_prelaunch_state() {
		$this->settings->save(
			array(
				'mode'        => 'enabled',
				'retry_after' => 0,
			)
		);
		$this->assertTrue( $this->settings->is_active() );
		$this->assertTrue( $this->settings->is_prelaunch() );
		$this->assertSame( 0, $this->settings->current_retry_after() );

		$this->settings->save( array( 'retry_after' => 1800 ) );
		$this->assertFalse( $this->settings->is_prelaunch() );
		$this->assertSame( 1800, $this->settings->current_retry_after() );
	}

	public function test_scheduled_retry_after_counts_down() {
		$this->settings->save(
			array(
				'mode'           => 'scheduled',
				'schedule_start' => time() - 60,
				'schedule_end'   => time() + 600,
			)
		);

		$this->assertTrue( $this->settings->is_active() );
		$this->assertFalse( $this->settings->is_prelaunch(), 'A scheduled window is never pre-launch.' );
		$this->assertEqualsWithDelta( 600, $this->settings->current_retry_after(), 2 );
	}

	public function test_plugin_template_is_registered() {
		$template = $this->settings->get_template();

		$this->assertNotNull( $template );
		$this->assertSame( 'maintenance', $template->slug );
		$this->assertSame( 'plugin', $this->settings->get_status()['template_source'] );
	}
}
