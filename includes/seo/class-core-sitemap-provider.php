<?php
/**
 * WordPress core sitemaps provider that lists Catazilo custom filenames.
 *
 * Core still builds wp-sitemap.xml; each index entry’s loc is rewritten to the
 * configured Catazilo route (e.g. /products.xml) via get_sitemap_entries().
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom WP_Sitemaps_Provider.
 */
class Core_Sitemap_Provider extends \WP_Sitemaps_Provider {
	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->name        = 'catazilo';
		$this->object_type = 'catazilo';
	}

	/**
	 * @return array<string, array{name:string,singular_name:string}>
	 */
	public function get_object_subtypes() {
		$out = array();
		foreach ( Sitemap_Manager::map() as $name => $entry ) {
			$out[ $name ] = array(
				'name'          => $entry['label'] ?? $name,
				'singular_name' => $entry['label'] ?? $name,
			);
		}
		return $out;
	}

	/**
	 * @param string $object_subtype Subtype.
	 * @param int    $page           Page.
	 * @return array<int, array{loc:string}>
	 */
	public function get_url_list( $page, $object_subtype = '' ) {
		unset( $page, $object_subtype );
		// Individual sitemap bodies are served by Sitemap_Renderer on custom routes.
		return array();
	}

	/**
	 * @param string $object_subtype Subtype.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		unset( $object_subtype );
		return 1;
	}

	/**
	 * Index entries pointing at the live Catazilo filenames.
	 *
	 * @return array<int, array{loc:string,lastmod?:string}>
	 */
	public function get_sitemap_entries() {
		require_once CATAZILO_PATH . 'includes/seo/class-sitemap-renderer.php';
		return Sitemap_Renderer::index_entries();
	}
}
