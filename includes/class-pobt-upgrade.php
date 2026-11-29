<?php
/**
 * Versioned data migrations for Planned Outage for Block Themes.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs one-time data migrations keyed on the stored pobt_db_version.
 *
 * Migrations run on plugins_loaded, before any front-end request is evaluated,
 * so an auto-updated site never serves requests against unmigrated options.
 */
class Pobt_Upgrade {

	/**
	 * Current data schema version.
	 */
	const DB_VERSION = 2;

	/**
	 * Option holding the stored schema version.
	 */
	const OPTION = 'pobt_db_version';

	/**
	 * Runs any pending migrations.
	 */
	public static function maybe_upgrade() {
		$installed = absint( get_option( self::OPTION, 0 ) );

		if ( $installed >= self::DB_VERSION ) {
			return;
		}

		if ( $installed < 2 ) {
			self::migrate_to_2();
		}

		update_option( self::OPTION, self::DB_VERSION );
	}

	/**
	 * 1.x → 2: replace the pobt_enabled boolean with the pobt_mode selector.
	 *
	 * Sites upgraded straight from 1.3.x still have pobt_enabled and no
	 * pobt_mode. Without this migration they would silently leave maintenance.
	 */
	private static function migrate_to_2() {
		// An explicit default bypasses any default from register_setting(),
		// so this really checks whether the option is stored.
		if ( null === get_option( 'pobt_mode', null ) ) {
			$has_schedule = absint( get_option( 'pobt_schedule_start', 0 ) ) && absint( get_option( 'pobt_schedule_end', 0 ) );

			if ( get_option( 'pobt_enabled', null ) ) {
				$mode = 'enabled';
			} elseif ( $has_schedule ) {
				$mode = 'scheduled';
			} else {
				$mode = 'disabled';
			}

			// Any existing pobt_enabled_at is preserved by the option hooks.
			add_option( 'pobt_mode', $mode );
		}

		delete_option( 'pobt_enabled' );
	}
}
