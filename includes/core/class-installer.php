<?php
/**
 * Activation routines.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs when the plugin is activated.
 */
class Installer {
	/**
	 * Activate for the current site or the whole network.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}

		self::activate_site();
	}

	/**
	 * Register content types and default settings for one site.
	 *
	 * @return void
	 */
	public static function activate_site() {
		Version_Manager::run();
		Options_Store::install_defaults();
		Product_Type::register();
		Product_Taxonomies::register();
		Attribute_Registry::register_taxonomies();
		flush_rewrite_rules();
	}
}
