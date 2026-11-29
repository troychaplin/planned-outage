<?php
/**
 * Full-page cache detection and purging.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects and purges known full-page caches so maintenance state changes are
 * visible to visitors immediately.
 */
class Pobt_Cache {

	/**
	 * Whether a flush is already queued for the end of this request.
	 *
	 * @var bool
	 */
	private static $flush_queued = false;

	/**
	 * Known full-page cache plugins.
	 *
	 * Each entry is detected by `detect` (callable name, class name, option or
	 * constant) and purged by `purge` (callable or action name).
	 *
	 * @return array[]
	 */
	private static function plugins() {
		$plugins = array(
			'surge'            => array(
				'label'  => 'Surge',
				'option' => 'surge_installed',
			),
			'wp-super-cache'   => array(
				'label'    => 'WP Super Cache',
				'function' => 'wp_cache_clear_cache',
			),
			'w3-total-cache'   => array(
				'label'    => 'W3 Total Cache',
				'function' => 'w3tc_flush_all',
			),
			'wp-fastest-cache' => array(
				'label'        => 'WP Fastest Cache',
				'class_method' => array( 'WpFastestCache', 'deleteCache' ),
			),
			'litespeed-cache'  => array(
				'label'  => 'LiteSpeed Cache',
				'class'  => 'LiteSpeed\Core',
				'action' => 'litespeed_purge_all',
			),
			'wp-rocket'        => array(
				'label'    => 'WP Rocket',
				'function' => 'rocket_clean_domain',
			),
			'sg-optimizer'     => array(
				'label'    => 'SiteGround Optimizer',
				'function' => 'sg_cachepress_purge_cache',
			),
			'breeze'           => array(
				'label'  => 'Breeze',
				'class'  => 'Breeze_PurgeCache',
				'action' => 'breeze_clear_all_cache',
			),
			'hummingbird'      => array(
				'label'  => 'Hummingbird',
				'class'  => 'Hummingbird\WP_Hummingbird',
				'action' => 'wphb_clear_page_cache',
			),
			'wp-engine'        => array(
				'label'        => 'WP Engine',
				'class_method' => array( 'WpeCommon', 'purge_varnish_cache' ),
			),
			'kinsta'           => array(
				'label' => 'Kinsta',
				'class' => 'Kinsta\Cache',
			),
		);

		/**
		 * Filters the list of known full-page cache integrations.
		 *
		 * @param array[] $plugins Integration definitions keyed by slug.
		 */
		return apply_filters( 'pobt_cache_plugins', $plugins );
	}

	/**
	 * Whether a given integration is present on this site.
	 *
	 * @param array $plugin Integration definition.
	 * @return bool
	 */
	private static function is_present( array $plugin ) {
		if ( isset( $plugin['option'] ) && get_option( $plugin['option'] ) ) {
			return true;
		}
		if ( isset( $plugin['function'] ) && function_exists( $plugin['function'] ) ) {
			return true;
		}
		if ( isset( $plugin['class_method'] ) && is_callable( $plugin['class_method'] ) ) {
			return true;
		}
		if ( isset( $plugin['class'] ) && class_exists( $plugin['class'] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Detects active full-page caches.
	 *
	 * @return string[] Labels of detected caches.
	 */
	public static function detect() {
		$detected = array();

		foreach ( self::plugins() as $plugin ) {
			if ( self::is_present( $plugin ) ) {
				$detected[] = $plugin['label'];
			}
		}

		if ( ! empty( $detected ) ) {
			return $detected;
		}

		// Fallback: an advanced-cache.php drop-in usually means page caching.
		if ( file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ) {
			return array( __( 'Full-page cache drop-in (advanced-cache.php)', 'planned-outage' ) );
		}

		$cache_dir = WP_CONTENT_DIR . '/cache';
		if ( is_dir( $cache_dir ) ) {
			$contents = array_diff( (array) scandir( $cache_dir ), array( '.', '..', 'index.php', 'index.html', '.htaccess' ) );
			if ( ! empty( $contents ) ) {
				return array( __( 'Page cache (wp-content/cache/ is not empty)', 'planned-outage' ) );
			}
		}

		return array();
	}

	/**
	 * Queues a single cache flush for the end of the current request.
	 *
	 * Several options often change in one save; this keeps it to one purge.
	 */
	public static function queue_flush() {
		if ( self::$flush_queued ) {
			return;
		}
		self::$flush_queued = true;
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Purges every detected full-page cache.
	 *
	 * The object cache is intentionally left alone: it does not store rendered
	 * pages, and flushing it is expensive on large sites.
	 */
	public static function flush() {
		self::$flush_queued = false;
		remove_action( 'shutdown', array( __CLASS__, 'flush' ) );

		foreach ( self::plugins() as $slug => $plugin ) {
			if ( ! self::is_present( $plugin ) ) {
				continue;
			}

			if ( isset( $plugin['action'] ) ) {
				do_action( $plugin['action'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Third-party purge hooks.
			} elseif ( isset( $plugin['function'] ) ) {
				call_user_func( $plugin['function'] );
			} elseif ( isset( $plugin['class_method'] ) ) {
				call_user_func( $plugin['class_method'] );
			}

			if ( 'kinsta' === $slug ) {
				self::purge_kinsta();
			}
		}

		$surge_cache_dir = WP_CONTENT_DIR . '/cache/surge';
		if ( get_option( 'surge_installed' ) && is_dir( $surge_cache_dir ) ) {
			self::delete_directory_contents( $surge_cache_dir );
		}

		/**
		 * Fires after Planned Outage purges known page caches.
		 *
		 * Hook in here to purge a host-level or CDN cache this plugin does not know about.
		 */
		do_action( 'pobt_flush_caches' );
	}

	/**
	 * Purges the Kinsta full-page cache via its MU plugin, if available.
	 */
	private static function purge_kinsta() {
		global $kinsta_cache;

		if ( is_object( $kinsta_cache ) && isset( $kinsta_cache->kinsta_cache_purge ) && is_callable( array( $kinsta_cache->kinsta_cache_purge, 'purge_complete_caches' ) ) ) {
			$kinsta_cache->kinsta_cache_purge->purge_complete_caches();
		}
	}

	/**
	 * Recursively deletes directory contents without removing the directory itself.
	 *
	 * @param string $dir Path to the directory.
	 */
	private static function delete_directory_contents( $dir ) {
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $file ) {
			if ( $file->isDir() ) {
				rmdir( $file->getRealPath() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $file->getRealPath() );
			}
		}
	}
}
