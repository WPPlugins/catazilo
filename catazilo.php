<?php
/**
 * Plugin Name: Catazilo - Product Catalog, Quote Requests & Filters
 * Plugin URI: https://wordpress.org/plugins/catazilo/
 * Description: Manage product catalogs, categories, brands, attributes, product galleries, filters, and quote requests without WooCommerce.
 * Version: 4.0.1
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: Smart Leading Solutions LLC
 * Author URI: https://smartleading.net/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: catazilo
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A second copy of Catazilo (for example uploaded into a different folder
// name) must not load: duplicate functions and classes would cause a fatal
// error. The first copy keeps running and an admin notice explains the fix.
if ( defined( 'CATAZILO_FILE' ) ) {
	if ( function_exists( 'add_action' ) ) {
		$catazilo_duplicate = __FILE__;
		add_action(
			'admin_notices',
			static function () use ( $catazilo_duplicate ) {
				$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
				if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-error"><p>' . esc_html(
					sprintf(
						/* translators: 1: active plugin folder, 2: duplicate plugin folder. */
						__( 'Catazilo is installed twice. The copy in "%1$s" is running; the copy in "%2$s" was not loaded. Deactivate and delete the copy you do not need under Plugins.', 'catazilo' ),
						basename( dirname( CATAZILO_FILE ) ),
						basename( dirname( $catazilo_duplicate ) )
					)
				) . '</p></div>';
			}
		);
	}
	return;
}

define( 'CATAZILO_VERSION', '4.0.1' );
define( 'CATAZILO_FILE', __FILE__ );
define( 'CATAZILO_PATH', plugin_dir_path( __FILE__ ) );
define( 'CATAZILO_URL', plugin_dir_url( __FILE__ ) );
define( 'CATAZILO_BASENAME', plugin_basename( __FILE__ ) );

// Core: storage keys first, every other file asks Data_Keys for identifiers.
require_once CATAZILO_PATH . 'includes/core/class-data-keys.php';
require_once CATAZILO_PATH . 'includes/functions/core-functions.php';
require_once CATAZILO_PATH . 'includes/functions/public-api.php';
require_once CATAZILO_PATH . 'includes/core/class-version-manager.php';
require_once CATAZILO_PATH . 'includes/core/class-installer.php';
require_once CATAZILO_PATH . 'includes/core/class-deactivation-handler.php';
require_once CATAZILO_PATH . 'includes/settings/class-options-store.php';

// Catalog data: products, taxonomies, attributes and editor tools.
require_once CATAZILO_PATH . 'includes/catalog-data/class-product-type.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-product-taxonomies.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-attribute-registry.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-attribute-value-manager.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-product-editor.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-brand-selector.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-duplicate-detector.php';
require_once CATAZILO_PATH . 'includes/catalog-data/class-sample-products.php';

// Front end: addresses, templates, catalog, shortcodes and blocks.
require_once CATAZILO_PATH . 'includes/frontend/class-url-router.php';
require_once CATAZILO_PATH . 'includes/frontend/class-template-engine.php';
require_once CATAZILO_PATH . 'includes/frontend/class-catalog-query.php';
require_once CATAZILO_PATH . 'includes/frontend/class-filter-sidebar.php';
require_once CATAZILO_PATH . 'includes/frontend/class-catalog-shortcode.php';
require_once CATAZILO_PATH . 'includes/frontend/class-product-fields.php';
require_once CATAZILO_PATH . 'includes/frontend/class-product-presenter.php';
require_once CATAZILO_PATH . 'includes/frontend/class-shortcode-registry.php';
require_once CATAZILO_PATH . 'includes/frontend/class-block-registry.php';

// REST API, CSV tools and sitemaps.
require_once CATAZILO_PATH . 'includes/api/class-rest-controller.php';
require_once CATAZILO_PATH . 'includes/tools/class-csv-tools.php';
require_once CATAZILO_PATH . 'includes/seo/class-sitemap-manager.php';

// Admin screens.
require_once CATAZILO_PATH . 'admin/class-admin-overview.php';
require_once CATAZILO_PATH . 'admin/class-product-list-table.php';
require_once CATAZILO_PATH . 'admin/class-category-fields.php';
require_once CATAZILO_PATH . 'admin/class-admin-screens.php';

// Bootstrap.
require_once CATAZILO_PATH . 'includes/core/class-kernel.php';

register_activation_hook( CATAZILO_FILE, array( 'Catazilo\\Installer', 'activate' ) );
register_deactivation_hook( CATAZILO_FILE, array( 'Catazilo\\Deactivation_Handler', 'deactivate' ) );

if ( did_action( 'plugins_loaded' ) ) {
	Catazilo\Kernel::init();
} else {
	add_action( 'plugins_loaded', array( 'Catazilo\\Kernel', 'init' ) );
}
