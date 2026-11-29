<?php
/**
 * Tests for Pobt_Schedule.
 *
 * @package Planned_Outage
 */

/**
 * Window status and date parsing.
 */
class ScheduleTest extends WP_UnitTestCase {

	/**
	 * Clears schedule options and the timezone after each test.
	 */
	public function tear_down() {
		delete_option( 'pobt_schedule_start' );
		delete_option( 'pobt_schedule_end' );
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 0 );
		parent::tear_down();
	}

	public function test_status_is_none_without_a_complete_window() {
		$schedule = new Pobt_Schedule();
		$this->assertSame( Pobt_Schedule::STATUS_NONE, $schedule->get_status() );

		update_option( 'pobt_schedule_start', 1000 );
		$this->assertSame( Pobt_Schedule::STATUS_NONE, $schedule->get_status() );
		$this->assertFalse( $schedule->is_window_active( 1500 ) );
	}

	public function test_status_across_window_boundaries() {
		update_option( 'pobt_schedule_start', 1000 );
		update_option( 'pobt_schedule_end', 2000 );
		$schedule = new Pobt_Schedule();

		$this->assertSame( Pobt_Schedule::STATUS_UPCOMING, $schedule->get_status( 999 ) );
		$this->assertSame( Pobt_Schedule::STATUS_ACTIVE, $schedule->get_status( 1000 ) );
		$this->assertSame( Pobt_Schedule::STATUS_ACTIVE, $schedule->get_status( 1999 ) );
		$this->assertSame( Pobt_Schedule::STATUS_PAST, $schedule->get_status( 2000 ) );

		$this->assertTrue( $schedule->is_window_active( 1000 ) );
		$this->assertFalse( $schedule->is_window_active( 2000 ), 'The end time is exclusive.' );
	}

	public function test_parse_datetime_formats() {
		update_option( 'timezone_string', 'America/Toronto' );

		// 2026-12-01 17:00 EST = 22:00 UTC.
		$expected = gmmktime( 22, 0, 0, 12, 1, 2026 );

		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( '2026-12-01T17:00' ) );
		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( '2026-12-01T17:00:00' ) );
		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( '2026-12-01 17:00' ) );
		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( '2026-12-01T22:00:00Z' ) );
		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( '2026-12-01T17:00:00-05:00' ) );
		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( $expected ) );
		$this->assertSame( $expected, Pobt_Schedule::parse_datetime( (string) $expected ) );
	}

	public function test_parse_datetime_rejects_invalid_values() {
		$this->assertSame( 0, Pobt_Schedule::parse_datetime( '' ) );
		$this->assertSame( 0, Pobt_Schedule::parse_datetime( null ) );
		$this->assertSame( 0, Pobt_Schedule::parse_datetime( array() ) );
		$this->assertSame( 0, Pobt_Schedule::parse_datetime( 'tomorrow' ) );
		$this->assertSame( 0, Pobt_Schedule::parse_datetime( '2026-13-45 99:00' ) );
		$this->assertSame( 0, Pobt_Schedule::parse_datetime( '2026-02-30 10:00' ), 'Overflowing dates are rejected, not rolled over.' );
	}

	public function test_parse_datetime_handles_dst_transitions() {
		update_option( 'timezone_string', 'America/Toronto' );

		// 02:30 does not exist on 2026-03-08 (clocks jump 02:00 -> 03:00).
		$gap = Pobt_Schedule::parse_datetime( '2026-03-08 02:30' );
		$this->assertGreaterThan( 0, $gap );
		$this->assertSame( gmmktime( 7, 30, 0, 3, 8, 2026 ), $gap, 'A time in the DST gap shifts forward.' );

		// Times either side of the gap are an hour of wall-clock apart but
		// an exact number of real seconds apart.
		$before = Pobt_Schedule::parse_datetime( '2026-03-08 01:00' );
		$after  = Pobt_Schedule::parse_datetime( '2026-03-08 04:00' );
		$this->assertSame( 2 * HOUR_IN_SECONDS, $after - $before );
	}

	public function test_format_round_trip_in_site_timezone() {
		update_option( 'timezone_string', 'Europe/Paris' );
		$schedule = new Pobt_Schedule();
		$ts       = Pobt_Schedule::parse_datetime( '2026-07-14T09:30' );

		$this->assertSame( '2026-07-14T09:30', $schedule->format_for_input( $ts ) );
		$this->assertSame( '', $schedule->format_for_input( 0 ) );
	}
}
