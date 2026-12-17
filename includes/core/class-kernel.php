<?php
/**
 * Plugin bootstrap.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads plugin services after WordPress is ready.
 */
class Kernel {
	/**
	 * Start the plugin when the environment is compatible.
	 *
	 * @return void
	 */
	public static function init() {
		if ( version_compare( PHP_VERSION, '8.0', '<' ) || version_compare( get_bloginfo( 'version' ), '6.4', '<' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'compatibility_notice' ) );
			return;
		}

		// Translations are loaded by WordPress itself (just-in-time loading for
		// the catazilo text domain), so no manual loader is needed.

		Version_Manager::maybe_run();

		Options_Store::init();
		Product_Type::init();
		Url_Router::init();
		Product_Taxonomies::init();
		Attribute_Registry::init();
		Product_Editor::init();
		Template_Engine::init();
		Catalog_Query::init();
		Shortcode_Registry::init();
		Catalog_Shortcode::init();
		Brand_Selector::init();
		Product_Fields::init();
		Attribute_Value_Manager::init();
		Block_Registry::init();
		Rest_Controller::init();
		Csv_Tools::init();
		Sitemap_Manager::init();
		Duplicate_Detector::init();
		Sample_Products::init();
		Admin_Screens::init();

		add_action( 'init', array( __CLASS__, 'register_image_sizes' ), 9 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_action( 'wp_initialize_site', array( __CLASS__, 'initialize_site' ) );
		add_filter( 'plugin_action_links_' . CATAZILO_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Notice shown when PHP or WordPress is too old.
	 *
	 * @return void
	 */
	public static function compatibility_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Catazilo requires WordPress 6.4 or newer and PHP 8.0 or newer.', 'catazilo' ) . '</p></div>';
	}

	/**
	 * Image sizes used by catalog cards and galleries.
	 *
	 * @return void
	 */
	public static function register_image_sizes() {
		add_image_size( catazilo_image_size( 'card' ), 800, 800, false );
		add_image_size( catazilo_image_size( 'gallery' ), 1200, 1200, false );
	}

	/**
	 * Flush permalinks once after activation or a permalink setting change.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrites() {
		if ( ! get_option( 'catazilo_flush_rewrites' ) ) {
			return;
		}
		flush_rewrite_rules( false );
		delete_option( 'catazilo_flush_rewrites' );
	}

	/**
	 * Prepare a new site when the plugin is network-active.
	 *
	 * @param \WP_Site $site New site.
	 * @return void
	 */
	public static function initialize_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( CATAZILO_BASENAME ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		Installer::activate_site();
		restore_current_blog();
	}

	/**
	 * Settings shortcut on the plugins screen.
	 *
	 * @param string[] $links Plugin action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			$url = admin_url( 'admin.php?page=catazilo-settings' );
			array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'catazilo' ) . '</a>' );
		}
		return $links;
	}
}
