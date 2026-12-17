<?php
/**
 * Version bookkeeping on activation and update.
 *
 * Product data (posts, terms, meta) is never touched here.
 *
 * @package Catazilo
 * @since   4.0.0
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs once whenever the stored version differs from the plugin version.
 */
final class Version_Manager {
	const VERSION_OPTION = 'catazilo_version';

	/**
	 * Run when the stored version differs from the plugin version.
	 *
	 * @return void
	 */
	public static function maybe_run() {
		if ( CATAZILO_VERSION !== (string) get_option( self::VERSION_OPTION, '' ) ) {
			self::run();
		}
	}

	/**
	 * Refresh rewrite rules and sitemap caches, then store the version.
	 *
	 * @return void
	 */
	public static function run() {
		update_option( 'catazilo_flush_rewrites', 1, false );
		delete_option( 'catazilo_sitemap_state' );
		update_option( self::VERSION_OPTION, CATAZILO_VERSION, false );
	}
}
