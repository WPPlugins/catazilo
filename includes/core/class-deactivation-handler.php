<?php
/**
 * Deactivation routines.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs when the plugin is deactivated. Product data is preserved.
 */
class Deactivation_Handler {
	/**
	 * Clear scheduled work and flush permalinks.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'catazilo_cleanup' );
		flush_rewrite_rules();
	}
}
