<?php
/**
 * Clears the site's page cache when what the public sees about a doctor
 * changes (approved, rejected, deactivated, deleted), so a cached doctors
 * list, home page or service page doesn't keep showing the old version.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Page_Cache
 *
 * Asks the common caching plugins (LiteSpeed, WP Rocket, W3 Total Cache,
 * WP Super Cache, WP Fastest Cache, SiteGround, Autoptimize) to purge,
 * at most once per request. Each call is
 * guarded, so nothing happens when a plugin isn't installed.
 */
class Page_Cache {

	/** @var bool */
	private static $purged = false;

	/**
	 * Purges every page cache it knows (once per request).
	 *
	 * @return void
	 */
	public static function purge_all() {
		if ( self::$purged ) {
			return;
		}

		self::$purged = true;

		// LiteSpeed Cache.
		do_action( 'litespeed_purge_all' );

		// WP Rocket.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}

		// WP Super Cache.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		// WP Fastest Cache.
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
		}

		// SiteGround Optimizer.
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		// Autoptimize.
		if ( class_exists( '\\autoptimizeCache' ) && method_exists( '\\autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}

		/**
		 * Fires after the plugin asked the page caches to purge, for any
		 * other cache (a host's, a CDN) to hook.
		 */
		do_action( 'doctor_ak_page_cache_purged' );
	}
}