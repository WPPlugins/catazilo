<?php
/**
 * Catazilo SEO sitemaps (provider-aware).
 *
 * Configurable public filenames (defaults):
 *   /product-sitemap.xml
 *   /product-cat.xml
 *
 * When Rank Math’s sitemap module is active, Catazilo registers Rank Math
 * providers under those filenames and excludes native CPT/tax duplicates.
 *
 * Without Rank Math, Catazilo serves the same filenames itself and hooks
 * WordPress core / Yoast indexes where supported.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sitemap integration layer.
 */
class Sitemap_Manager {
	const PRODUCTS   = 'catazilo-products';
	const CATEGORIES = 'catazilo-product-categories';

	const DEFAULT_MAX_URLS  = 10000;
	const PROTOCOL_MAX_URLS = 50000;

	/**
	 * Active sitemap definitions (enabled + indexable only).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function map() {
		$settings = catazilo_get_settings();
		$defs     = array(
			self::PRODUCTS   => array(
				'kind'           => 'post',
				'type'           => catazilo_post_type(),
				'enabled_key'    => 'sitemap_products_enabled',
				'slug_key'       => 'sitemap_products_slug',
				'default_prefix' => 'product-sitemap',
				'label'          => __( 'Products sitemap', 'catazilo' ),
				'aliases'        => array( Data_Keys::post_type(), 'products', 'product-sitemap' ),
			),
			self::CATEGORIES => array(
				'kind'           => 'term',
				'type'           => catazilo_taxonomy( 'category' ),
				'enabled_key'    => 'sitemap_categories_enabled',
				'slug_key'       => 'sitemap_categories_slug',
				'default_prefix' => 'product-cat',
				'label'          => __( 'Product categories sitemap', 'catazilo' ),
				'aliases'        => array( Data_Keys::taxonomy( 'category' ), 'product-category', 'product-categories', 'product-cat' ),
			),
		);

		$map = array();
		foreach ( $defs as $name => $entry ) {
			if ( empty( $settings[ $entry['enabled_key'] ] ) ) {
				continue;
			}
			if ( 'term' === $entry['kind'] ) {
				$tax = get_taxonomy( $entry['type'] );
				if ( ! $tax || empty( $tax->publicly_queryable ) ) {
					continue;
				}
			}
			$prefix = catazilo_sanitize_sitemap_slug(
				(string) ( $settings[ $entry['slug_key'] ] ?? $entry['default_prefix'] ),
				$entry['default_prefix']
			);
			$history = (array) get_option( 'catazilo_sitemap_prefix_history', array() );
			$aliases = (array) $entry['aliases'];
			if ( ! empty( $history[ $name ] ) && is_array( $history[ $name ] ) ) {
				$aliases = array_values( array_unique( array_merge( $aliases, $history[ $name ] ) ) );
			}
			$map[ $name ] = array(
				'kind'    => $entry['kind'],
				'type'    => $entry['type'],
				'prefix'  => $prefix,
				'label'   => $entry['label'],
				'aliases' => $aliases,
			);
		}

		/**
		 * Filters the Catazilo sitemap map.
		 *
		 * @param array<string, array<string, mixed>> $map Sitemap type => settings.
		 */
		return (array) apply_filters( 'catazilo_sitemap_map', $map );
	}

	/**
	 * All sitemap definitions for the admin UI (including disabled).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function admin_defs() {
		$settings = catazilo_get_settings();
		return array(
			self::PRODUCTS   => array(
				'label'       => __( 'Products sitemap', 'catazilo' ),
				'enabled'     => ! empty( $settings['sitemap_products_enabled'] ),
				'enabled_key' => 'sitemap_products_enabled',
				'slug_key'    => 'sitemap_products_slug',
				'slug'        => catazilo_sanitize_sitemap_slug( (string) ( $settings['sitemap_products_slug'] ?? 'product-sitemap' ), 'product-sitemap' ),
				'archives'    => true,
			),
			self::CATEGORIES => array(
				'label'       => __( 'Product categories sitemap', 'catazilo' ),
				'enabled'     => ! empty( $settings['sitemap_categories_enabled'] ),
				'enabled_key' => 'sitemap_categories_enabled',
				'slug_key'    => 'sitemap_categories_slug',
				'slug'        => catazilo_sanitize_sitemap_slug( (string) ( $settings['sitemap_categories_slug'] ?? 'product-cat' ), 'product-cat' ),
				'archives'    => true,
			),
		);
	}

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_xml' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_xsl' ), 0 );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'filter_wp_post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'filter_wp_taxonomies' ) );
		add_filter( 'wp_sitemaps_index_entry', array( __CLASS__, 'filter_wp_index_entry' ), 10, 4 );
		add_action( 'wp_sitemaps_init', array( __CLASS__, 'augment_wp_index' ) );
		add_filter( 'wpseo_sitemap_index', array( __CLASS__, 'yoast_index' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( __CLASS__, 'yoast_exclude_post_type' ), 10, 2 );
		add_filter( 'wpseo_sitemap_exclude_taxonomy', array( __CLASS__, 'yoast_exclude_taxonomy' ), 10, 2 );
	}

	/**
	 * @param bool   $exclude   Excluded.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function yoast_exclude_post_type( $exclude, $post_type ) {
		return self::is_own_post_type( $post_type ) ? true : $exclude;
	}

	/**
	 * @param bool   $exclude  Excluded.
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	public static function yoast_exclude_taxonomy( $exclude, $taxonomy ) {
		return self::is_own_taxonomy( $taxonomy ) ? true : $exclude;
	}

	/**
	 * Detect the active sitemap provider for admin status.
	 *
	 * @return string rank-math|yoast|wordpress|none
	 */
	public static function active_provider() {
		if ( self::rank_math_sitemaps_active() ) {
			return 'rank-math';
		}
		if ( defined( 'WPSEO_VERSION' ) && class_exists( '\WPSEO_Sitemaps' ) ) {
			return 'yoast';
		}
		if ( function_exists( 'wp_sitemaps_get_server' ) && (bool) apply_filters( 'wp_sitemaps_enabled', true ) ) {
			return 'wordpress';
		}
		return 'none';
	}

	/**
	 * Human label for the active provider.
	 *
	 * @return string
	 */
	public static function provider_label() {
		switch ( self::active_provider() ) {
			case 'rank-math':
				return __( 'Rank Math', 'catazilo' );
			case 'yoast':
				return __( 'Yoast SEO', 'catazilo' );
			case 'wordpress':
				return __( 'WordPress native', 'catazilo' );
			default:
				return __( 'Catazilo (standalone)', 'catazilo' );
		}
	}

	/**
	 * Sitemap index URL for the active provider.
	 *
	 * @return string
	 */
	public static function index_url() {
		switch ( self::active_provider() ) {
			case 'rank-math':
				return self::rank_math_index_url();
			case 'yoast':
				// Yoast's router knows its base and the plain-permalink form.
				if ( class_exists( '\WPSEO_Sitemaps_Router' ) && method_exists( '\WPSEO_Sitemaps_Router', 'get_base_url' ) ) {
					return (string) \WPSEO_Sitemaps_Router::get_base_url( 'sitemap_index.xml' );
				}
				return home_url( 'sitemap_index.xml' );
			case 'wordpress':
				// Core API: /wp-sitemap.xml, or ?sitemap=index without pretty permalinks.
				return function_exists( 'get_sitemap_url' ) ? (string) get_sitemap_url( 'index' ) : '';
			default:
				return '';
		}
	}

	/**
	 * Rank Math sitemap index address, from Rank Math's own router when available.
	 *
	 * @return string
	 */
	private static function rank_math_index_url() {
		$slug = class_exists( '\RankMath\Sitemap\Sitemap' ) && method_exists( '\RankMath\Sitemap\Sitemap', 'get_sitemap_index_slug' )
			? (string) \RankMath\Sitemap\Sitemap::get_sitemap_index_slug()
			: 'sitemap_index';
		if ( class_exists( '\RankMath\Sitemap\Router' ) && method_exists( '\RankMath\Sitemap\Router', 'get_base_url' ) ) {
			return (string) \RankMath\Sitemap\Router::get_base_url( $slug . '.xml' );
		}
		return home_url( self::base() . $slug . '.xml' );
	}

	/**
	 * @return bool
	 */
	public static function rank_math_sitemaps_active() {
		if ( ! class_exists( '\RankMath\Helper' ) || ! method_exists( '\RankMath\Helper', 'is_module_active' ) ) {
			return false;
		}
		return (bool) \RankMath\Helper::is_module_active( 'sitemap' );
	}

	/**
	 * @return int
	 */
	public static function max_urls() {
		/**
		 * Filters how many URLs one Catazilo sitemap file holds.
		 *
		 * @param int $max Default 10,000; capped at 49,999.
		 */
		$max = (int) apply_filters( 'catazilo_sitemap_max_urls', self::DEFAULT_MAX_URLS );
		return min( self::PROTOCOL_MAX_URLS - 1, max( 1, $max ) );
	}

	/**
	 * Register rewrite rules and provider hooks.
	 *
	 * @return void
	 */
	public static function register() {
		require_once CATAZILO_PATH . 'includes/seo/class-sitemap-renderer.php';

		$provider = self::active_provider();
		$prefixes = array();
		foreach ( self::map() as $name => $entry ) {
			$prefixes[ $name ] = $entry['prefix'];
		}
		$state  = $provider . ':' . CATAZILO_VERSION . ':' . md5( wp_json_encode( $prefixes ) );
		$change = get_option( 'catazilo_sitemap_state' ) !== $state;
		if ( $change ) {
			update_option( 'catazilo_sitemap_state', $state, false );
			update_option( 'catazilo_flush_rewrites', 1, false );
		}

		$base = self::base();
		foreach ( self::map() as $name => $entry ) {
			$prefix = preg_quote( $base . $entry['prefix'], '#' );
			if ( 'rank-math' === $provider ) {
				// Hand the configured public filenames to Rank Math so its Generator
				// emits Rank Math XML + main-sitemap.xsl styling (Catazilo does not intercept it).
				add_rewrite_rule( '^' . $prefix . '(?:-([0-9]+))?\.xml$', 'index.php?sitemap=' . $name . '&sitemap_n=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $prefix . '[0-9]+\.xml$', 'index.php?sitemap=' . $name . '&sitemap_n=1', 'top' );
			} else {
				add_rewrite_rule( '^' . $prefix . '(?:-([0-9]+))?\.xml$', 'index.php?catazilo_sitemap=' . $name . '&catazilo_sitemap_n=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $prefix . '[0-9]+\.xml$', 'index.php?catazilo_sitemap=' . $name . '&catazilo_sitemap_n=1', 'top' );
			}
		}
		// Fallback XSL when no SEO plugin stylesheet is available.
		add_rewrite_rule( '^' . preg_quote( $base . Sitemap_Renderer::FALLBACK_XSL_SLUG, '#' ) . '\.xsl$', 'index.php?catazilo_sitemap_xsl=1', 'top' );
		add_rewrite_tag( '%catazilo_sitemap%', '([^&]+)' );
		add_rewrite_tag( '%catazilo_sitemap_n%', '([0-9]+)' );
		add_rewrite_tag( '%catazilo_sitemap_xsl%', '([0-9]+)' );
		add_filter(
			'query_vars',
			static function ( $vars ) {
				$vars[] = 'catazilo_sitemap';
				$vars[] = 'catazilo_sitemap_n';
				$vars[] = 'catazilo_sitemap_xsl';
				return $vars;
			}
		);
		add_action( 'parse_query', array( __CLASS__, 'redirect_standalone' ), 0 );

		if ( 'rank-math' === $provider ) {
			add_filter( 'rank_math/sitemap/providers', array( __CLASS__, 'providers' ) );
			add_filter( 'rank_math/sitemap/exclude_post_type', array( __CLASS__, 'exclude_post_type' ), 10, 2 );
			add_filter( 'rank_math/sitemap/exclude_taxonomy', array( __CLASS__, 'exclude_taxonomy' ), 10, 2 );
			// Claim configured public filenames before Rank Math (priority 1) parses
			// {stem}-sitemap.xml — e.g. product-sitemap.xml must NOT become type "product".
			add_action( 'parse_query', array( __CLASS__, 'claim_rank_math_route' ), 0 );
			add_filter( 'rank_math/sitemap/build_type', array( __CLASS__, 'rank_math_build_type' ) );
			add_action( 'parse_query', array( __CLASS__, 'redirect' ), 0 );
			add_action( 'rank_math/sitemap/invalidated_storage', array( __CLASS__, 'invalidate_aliases' ) );
			add_filter( 'rank_math/settings/sitemap', array( __CLASS__, 'admin_sitemap_urls' ), 20 );
			add_action( 'save_post', array( __CLASS__, 'watch_post' ), 10, 2 );
			add_action( 'before_delete_post', array( __CLASS__, 'watch_post' ), 10, 2 );
			foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'watch_post_meta' ), 10, 3 );
			}
			foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'watch_term' ), 10, 3 );
			}
			foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'watch_term_meta' ), 10, 3 );
			}
			add_action( 'set_object_terms', array( __CLASS__, 'watch_object_terms' ), 10, 4 );
			add_action( 'shutdown', array( __CLASS__, 'clear_queued' ), 0 );
		}

		if ( $change ) {
			self::clear_caches();
		}
	}

	/**
	 * Serve Catazilo sitemap XML for the configured public filenames.
	 *
	 * Rank Math: when rewrite rules already mapped the request to Rank Math’s
	 * `sitemap` query var, Rank Math serves (with Rank Math XSL). This method
	 * only hands off when a REQUEST_URI fallback is needed (stale rewrites).
	 *
	 * Yoast / WordPress / none: Catazilo renders XML and attaches the
	 * provider’s discovered stylesheet PI (or the Catazilo fallback XSL).
	 *
	 * @return void
	 */
	public static function maybe_serve_xml() {
		require_once CATAZILO_PATH . 'includes/seo/class-sitemap-renderer.php';

		$provider = self::active_provider();
		$name     = (string) get_query_var( 'catazilo_sitemap' );
		$page     = (string) get_query_var( 'catazilo_sitemap_n' );
		$resolved = self::resolve_from_request_path();

		if ( 'rank-math' === $provider ) {
			// Configured Catazilo file name: recover if Rank Math matched the colliding
			// {stem}-sitemap.xml pattern (product-sitemap.xml → type "product") or 404'd.
			if ( $resolved && class_exists( '\RankMath\Sitemap\Sitemap_XML' ) ) {
				global $wp_query;
				$current = (string) get_query_var( 'sitemap' );
				$failed  = ( $wp_query instanceof \WP_Query && $wp_query->is_404() )
					|| ( '' !== $current && $current !== $resolved['name'] );
				if ( ! $failed && '' !== $current && $current === $resolved['name'] ) {
					// Rank Math already served successfully (would have died).
					return;
				}
				if ( $wp_query instanceof \WP_Query ) {
					$wp_query->is_404 = false;
				}
				status_header( 200 );
				set_query_var( 'sitemap', $resolved['name'] );
				set_query_var( 'sitemap_n', ctype_digit( $resolved['page'] ) ? $resolved['page'] : '' );
				new \RankMath\Sitemap\Sitemap_XML( $resolved['name'] );
				return;
			}
			// A Rank Math sitemap that is not Catazilo's — leave it alone.
			if ( '' !== (string) get_query_var( 'sitemap' ) ) {
				return;
			}
		}

		if ( '' === $name && $resolved ) {
			$name = $resolved['name'];
			$page = $resolved['page'];
		}

		if ( '' === $name ) {
			return;
		}

		Sitemap_Renderer::render( $name, ctype_digit( $page ) ? (int) $page : 1 );
	}

	/**
	 * Force Rank Math’s sitemap query var to the Catazilo type when the
	 * public filename matches a configured Catazilo sitemap.
	 *
	 * Root cause of /product-sitemap.xml 404: Rank Math’s rewrite
	 * `([^/]+?)-sitemap([0-9]+)?\.xml` captures type "product", which no
	 * Catazilo provider handles. /product-cat.xml does not match that
	 * pattern, which is why categories kept working.
	 *
	 * Runs at parse_query priority 0, before Rank Math’s handler (priority 1).
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function claim_rank_math_route( $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( 'rank-math' !== self::active_provider() ) {
			return;
		}
		$resolved = self::resolve_from_request_path();
		if ( ! $resolved ) {
			return;
		}
		$query->set( 'sitemap', $resolved['name'] );
		$query->set( 'sitemap_n', ctype_digit( $resolved['page'] ) ? $resolved['page'] : '' );
	}

	/**
	 * Belt-and-suspenders: remap Rank Math build type from the request path.
	 *
	 * @param string $type Sitemap type Rank Math resolved.
	 * @return string
	 */
	public static function rank_math_build_type( $type ) {
		$resolved = self::resolve_from_request_path();
		if ( $resolved ) {
			return $resolved['name'];
		}
		return $type;
	}

	/**
	 * Serve the Catazilo fallback XSL when requested.
	 *
	 * @return void
	 */
	public static function maybe_serve_xsl() {
		require_once CATAZILO_PATH . 'includes/seo/class-sitemap-renderer.php';

		$serve = (string) get_query_var( 'catazilo_sitemap_xsl' );
		if ( '' === $serve ) {
			$path = ltrim( self::request_path(), '/' );
			$base = self::base();
			if ( '' !== $base && 0 === strpos( $path, $base ) ) {
				$path = substr( $path, strlen( $base ) );
			}
			if ( Sitemap_Renderer::FALLBACK_XSL_SLUG . '.xsl' === $path ) {
				$serve = '1';
			}
		}
		if ( '' === $serve || '0' === $serve ) {
			return;
		}
		Sitemap_Renderer::render_fallback_xsl();
	}

	/**
	 * Resolve a Catazilo sitemap type from REQUEST_URI when rewrites are stale.
	 *
	 * @return array{name:string,page:string}|null
	 */
	private static function resolve_from_request_path() {
		$path = ltrim( self::request_path(), '/' );
		$base = self::base();
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		foreach ( self::map() as $map_name => $entry ) {
			$prefix = preg_quote( $entry['prefix'], '#' );
			// product-sitemap.xml | product-sitemap-2.xml (Catazilo) | product-sitemap2.xml (Rank Math style).
			if ( preg_match( '#^' . $prefix . '(?:-([0-9]+)|([0-9]+))?\.xml$#', $path, $m ) ) {
				$page = '';
				if ( ! empty( $m[1] ) ) {
					$page = $m[1];
				} elseif ( ! empty( $m[2] ) ) {
					$page = $m[2];
				}
				return array(
					'name' => $map_name,
					'page' => $page,
				);
			}
		}
		return null;
	}

	/**
	 * Absolute URL of a sitemap file.
	 *
	 * @param string $name Sitemap type.
	 * @param int    $page Page number.
	 * @return string
	 */
	public static function url( $name, $page = 1 ) {
		$map = self::map();
		if ( ! isset( $map[ $name ] ) ) {
			// Preview URL for disabled entries still useful in admin.
			$defs = self::admin_defs();
			if ( ! isset( $defs[ $name ] ) ) {
				return '';
			}
			$prefix = $defs[ $name ]['slug'];
		} else {
			$prefix = $map[ $name ]['prefix'];
		}
		$page = max( 1, (int) $page );
		global $wp_rewrite;
		if ( $wp_rewrite instanceof \WP_Rewrite && $wp_rewrite->using_permalinks() ) {
			return home_url( self::base() . $prefix . ( $page > 1 ? '-' . $page : '' ) . '.xml' );
		}
		$args = array( 'catazilo_sitemap' => $name );
		if ( $page > 1 ) {
			$args['catazilo_sitemap_n'] = $page;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * @param object[] $providers Providers.
	 * @return object[]
	 */
	public static function providers( $providers ) {
		$providers = is_array( $providers ) ? $providers : array();
		if ( ! class_exists( '\RankMath\Sitemap\Providers\Post_Type' ) || ! class_exists( '\RankMath\Sitemap\Providers\Taxonomy' ) ) {
			return $providers;
		}
		require_once CATAZILO_PATH . 'includes/seo/class-rank-math-sitemaps.php';
		foreach ( $providers as $provider ) {
			if ( $provider instanceof Rank_Math_Product_Sitemap ) {
				return $providers;
			}
		}
		$map = self::map();
		if ( isset( $map[ self::PRODUCTS ] ) ) {
			$providers[] = new Rank_Math_Product_Sitemap();
		}
		if ( isset( $map[ self::CATEGORIES ] ) ) {
			$providers[] = new Rank_Math_Category_Sitemap();
		}
		return $providers;
	}

	/**
	 * @param bool   $exclude   Excluded.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function exclude_post_type( $exclude, $post_type ) {
		return self::is_own_post_type( $post_type ) ? true : $exclude;
	}

	/**
	 * @param bool   $exclude  Excluded.
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	public static function exclude_taxonomy( $exclude, $taxonomy ) {
		return self::is_own_taxonomy( $taxonomy ) ? true : $exclude;
	}

	/**
	 * Keep Catazilo CPT out of the native posts sitemap provider.
	 *
	 * @param array<string, \WP_Post_Type> $post_types Post types.
	 * @return array<string, \WP_Post_Type>
	 */
	public static function filter_wp_post_types( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}
		foreach ( array_keys( $post_types ) as $name ) {
			if ( self::is_own_post_type( $name ) ) {
				unset( $post_types[ $name ] );
			}
		}
		return $post_types;
	}

	/**
	 * Keep Catazilo taxonomies out of the native taxonomies sitemap provider.
	 *
	 * @param array<string, \WP_Taxonomy> $taxonomies Taxonomies.
	 * @return array<string, \WP_Taxonomy>
	 */
	public static function filter_wp_taxonomies( $taxonomies ) {
		if ( ! is_array( $taxonomies ) ) {
			return $taxonomies;
		}
		foreach ( array_keys( $taxonomies ) as $name ) {
			if ( self::is_own_taxonomy( $name ) ) {
				unset( $taxonomies[ $name ] );
			}
		}
		return $taxonomies;
	}

	/**
	 * Remove core index entries for Catazilo post type / taxonomies.
	 *
	 * @param array  $entry   Entry.
	 * @param string $type    Type.
	 * @param string $subtype Subtype.
	 * @param int    $page    Page.
	 * @return array
	 */
	public static function filter_wp_index_entry( $entry, $type, $subtype, $page ) {
		unset( $page );
		if ( self::rank_math_sitemaps_active() || ! is_array( $entry ) ) {
			return $entry;
		}
		if ( ( 'post' === $type || 'posts' === $type ) && self::is_own_post_type( $subtype ) ) {
			return array();
		}
		if ( ( 'term' === $type || 'taxonomies' === $type ) && self::is_own_taxonomy( $subtype ) ) {
			return array();
		}
		if ( 'catazilo' === $type && empty( $entry['loc'] ) ) {
			return array();
		}
		return $entry;
	}

	/**
	 * Register a core sitemaps provider that points the index at our custom filenames.
	 *
	 * @return void
	 */
	public static function augment_wp_index() {
		if ( self::rank_math_sitemaps_active() || 'wordpress' !== self::active_provider() ) {
			return;
		}
		if ( ! class_exists( '\WP_Sitemaps_Provider' ) || ! function_exists( 'wp_register_sitemap_provider' ) ) {
			return;
		}
		require_once CATAZILO_PATH . 'includes/seo/class-core-sitemap-provider.php';
		wp_register_sitemap_provider( 'catazilo', new Core_Sitemap_Provider() );
	}

	/**
	 * Inject Catazilo sitemap locs into Yoast’s index XML string.
	 *
	 * @param string $xml Partial index XML (entries only).
	 * @return string
	 */
	public static function yoast_index( $xml ) {
		if ( self::rank_math_sitemaps_active() ) {
			return $xml;
		}
		require_once CATAZILO_PATH . 'includes/seo/class-sitemap-renderer.php';
		$extra = '';
		foreach ( Sitemap_Renderer::index_entries() as $row ) {
			$extra .= "\n<sitemap><loc>" . esc_xml( $row['loc'] ) . '</loc>';
			if ( ! empty( $row['lastmod'] ) ) {
				$extra .= '<lastmod>' . esc_xml( $row['lastmod'] ) . '</lastmod>';
			}
			$extra .= '</sitemap>';
		}
		return $xml . $extra;
	}

	/**
	 * Whether Rank Math include toggles allow listing (products/categories).
	 *
	 * @param string $kind 'post' or 'term'.
	 * @param string $taxonomy Optional taxonomy for term kinds.
	 * @return bool
	 */
	public static function is_included( $kind, $taxonomy = '' ) {
		if ( ! class_exists( '\RankMath\Helper' ) || ! method_exists( '\RankMath\Helper', 'get_settings' ) ) {
			return true;
		}
		if ( 'term' === $kind ) {
			$tax = $taxonomy ? $taxonomy : catazilo_taxonomy( 'category' );
			return (bool) \RankMath\Helper::get_settings( 'sitemap.tax_' . $tax . '_sitemap' );
		}
		return (bool) \RankMath\Helper::get_settings( 'sitemap.pt_' . catazilo_post_type() . '_sitemap' );
	}

	/**
	 * @param array<string, mixed> $tabs Tabs.
	 * @return array<string, mixed>
	 */
	public static function admin_sitemap_urls( $tabs ) {
		if ( ! is_array( $tabs ) ) {
			return $tabs;
		}
		$post_type  = catazilo_post_type();
		$taxonomy   = catazilo_taxonomy( 'category' );
		$products   = self::url( self::PRODUCTS );
		$categories = self::url( self::CATEGORIES );
		$post_key   = 'sitemap-post-type-' . $post_type;
		if ( isset( $tabs[ $post_key ] ) && '' !== $products ) {
			$tabs[ $post_key ]['after_row'] = self::admin_sitemap_notice(
				$products,
				'pt_' . $post_type . '_sitemap',
				sprintf(
					/* translators: %s: sitemap filename. */
					__( 'Catazilo serves this as /%s (the Rank Math post-type filename redirects here).', 'catazilo' ),
					basename( (string) wp_parse_url( $products, PHP_URL_PATH ) )
				)
			);
			if ( ! isset( $tabs[ $post_key ]['json'] ) || ! is_array( $tabs[ $post_key ]['json'] ) ) {
				$tabs[ $post_key ]['json'] = array();
			}
			if ( ! isset( $tabs[ $post_key ]['json'][ $post_type ] ) || ! is_array( $tabs[ $post_key ]['json'][ $post_type ] ) ) {
				$tabs[ $post_key ]['json'][ $post_type ] = array();
			}
			$tabs[ $post_key ]['json'][ $post_type ]['sitemapUrl'] = $products;
		}
		$tax_key = 'sitemap-taxonomy-' . $taxonomy;
		if ( isset( $tabs[ $tax_key ] ) && '' !== $categories ) {
			$tabs[ $tax_key ]['after_row'] = self::admin_sitemap_notice(
				$categories,
				'tax_' . $taxonomy . '_sitemap',
				sprintf(
					/* translators: %s: sitemap filename. */
					__( 'Catazilo serves this as /%s (the Rank Math taxonomy filename redirects here).', 'catazilo' ),
					basename( (string) wp_parse_url( $categories, PHP_URL_PATH ) )
				)
			);
			if ( ! isset( $tabs[ $tax_key ]['json'] ) || ! is_array( $tabs[ $tax_key ]['json'] ) ) {
				$tabs[ $tax_key ]['json'] = array();
			}
			if ( ! isset( $tabs[ $tax_key ]['json'][ $taxonomy ] ) || ! is_array( $tabs[ $tax_key ]['json'][ $taxonomy ] ) ) {
				$tabs[ $tax_key ]['json'][ $taxonomy ] = array();
			}
			$tabs[ $tax_key ]['json'][ $taxonomy ]['sitemapUrl'] = $categories;
		}
		return $tabs;
	}

	/**
	 * @param string $url   URL.
	 * @param string $field Field.
	 * @param string $extra Extra.
	 * @return string
	 */
	private static function admin_sitemap_notice( $url, $field, $extra ) {
		$link = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
		/* translators: %s: sitemap URL link. */
		$line = sprintf( esc_html__( 'Sitemap URL: %s', 'catazilo' ), $link );
		$line .= ' ' . esc_html( $extra );
		return '<div class="notice notice-alt notice-info info inline rank-math-notice"><p>'
			. $line
			. '</p><div class="rank-math-cmb-dependency hidden" data-relation="or"><span class="hidden" data-field="'
			. esc_attr( $field )
			. '" data-comparison="=" data-value="on"></span></div></div>';
	}

	/**
	 * Rank Math: redirect a native sitemap name, or a file name used before
	 * the sitemap was renamed in the settings, to the current public file name.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function redirect( $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return;
		}
		$requested = (string) get_query_var( 'sitemap' );
		if ( '' === $requested || '1' === $requested ) {
			return;
		}
		$target = '';
		foreach ( self::map() as $name => $entry ) {
			if ( $name === $requested ) {
				$page      = (string) get_query_var( 'sitemap_n' );
				$canonical = self::url( $name, ctype_digit( $page ) ? (int) $page : 1 );
				if ( self::request_path() !== (string) wp_parse_url( $canonical, PHP_URL_PATH ) && self::using_permalinks() ) {
					$target = $canonical;
				}
				break;
			}
			if ( in_array( $requested, (array) $entry['aliases'], true ) && ! self::is_foreign( $requested ) ) {
				$target = self::url( $name );
				break;
			}
		}
		if ( '' === $target ) {
			return;
		}
		do_action( 'litespeed_control_set_nocache', 'Catazilo sitemap redirect' );
		wp_safe_redirect( $target, 301, 'Catazilo' );
		exit;
	}

	/**
	 * Standalone redirect from historic prefixes to the current filename.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function redirect_standalone( $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return;
		}
		$path = ltrim( self::request_path(), '/' );
		if ( ! preg_match( '#^(.+?)(?:-([0-9]+))?\.xml$#', $path, $m ) ) {
			return;
		}
		$stem = $m[1];
		$page = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 1;
		foreach ( self::map() as $name => $entry ) {
			if ( $stem === $entry['prefix'] ) {
				return;
			}
			$history = (array) get_option( 'catazilo_sitemap_prefix_history', array() );
			$old     = isset( $history[ $name ] ) ? (array) $history[ $name ] : array();
			if ( in_array( $stem, $old, true ) || in_array( $stem, (array) $entry['aliases'], true ) ) {
				wp_safe_redirect( self::url( $name, $page ), 301, 'Catazilo' );
				exit;
			}
		}
	}

	/**
	 * Remember a previous prefix when an admin renames a sitemap.
	 *
	 * @param string $name   Type key.
	 * @param string $old    Previous prefix.
	 * @param string $new    New prefix.
	 * @return void
	 */
	public static function remember_prefix( $name, $old, $new ) {
		$old = strtolower( trim( (string) $old ) );
		$old = preg_replace( '/\.xml$/i', '', $old );
		$old = sanitize_title( (string) $old );
		$new = catazilo_sanitize_sitemap_slug( $new, $new );
		if ( '' === $old || '' === $new || $old === $new ) {
			return;
		}
		$history = (array) get_option( 'catazilo_sitemap_prefix_history', array() );
		if ( ! isset( $history[ $name ] ) || ! is_array( $history[ $name ] ) ) {
			$history[ $name ] = array();
		}
		$history[ $name ][] = $old;
		$history[ $name ]   = array_values( array_unique( array_filter( $history[ $name ] ) ) );
		// Cap history length.
		$history[ $name ] = array_slice( $history[ $name ], -10 );
		update_option( 'catazilo_sitemap_prefix_history', $history, false );
	}

	/**
	 * @param string $name Name.
	 * @return bool
	 */
	private static function is_foreign( $name ) {
		if ( self::is_own_post_type( $name ) || self::is_own_taxonomy( $name ) ) {
			return false;
		}
		return post_type_exists( $name ) || taxonomy_exists( $name );
	}

	/**
	 * @param string $name Post type.
	 * @return bool
	 */
	private static function is_own_post_type( $name ) {
		return Data_Keys::post_type() === (string) $name;
	}

	/**
	 * @param string $name Taxonomy.
	 * @return bool
	 */
	private static function is_own_taxonomy( $name ) {
		return Data_Keys::owns_taxonomy( (string) $name );
	}

	/**
	 * @return bool
	 */
	private static function using_permalinks() {
		global $wp_rewrite;
		return $wp_rewrite instanceof \WP_Rewrite && $wp_rewrite->using_permalinks();
	}

	/**
	 * @return string
	 */
	private static function request_path() {
		return catazilo_request_path();
	}

	/**
	 * Rank Math sitemap base.
	 *
	 * @return string
	 */
	private static function base() {
		if ( class_exists( '\RankMath\Sitemap\Router' ) && method_exists( '\RankMath\Sitemap\Router', 'get_sitemap_base' ) ) {
			return (string) \RankMath\Sitemap\Router::get_sitemap_base();
		}
		return '';
	}

	const WATCHED_META = array( 'rank_math_robots', 'rank_math_canonical_url', '_thumbnail_id', '_yoast_wpseo_meta-robots-noindex' );

	/**
	 * @var array<string, true>
	 */
	private static $queued = array();

	/**
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post.
	 * @return void
	 */
	public static function watch_post( $post_id, $post = null ) {
		$type = $post instanceof \WP_Post ? $post->post_type : get_post_type( $post_id );
		if ( self::is_own_post_type( $type ) && ! wp_is_post_revision( $post_id ) ) {
			self::$queued[ self::PRODUCTS ]   = true;
			self::$queued[ self::CATEGORIES ] = true;
		}
	}

	/**
	 * @param int|int[] $meta_id   Meta ID(s).
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public static function watch_post_meta( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::WATCHED_META, true ) ) {
			self::watch_post( (int) $object_id );
		}
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function watch_term( $term_id, $tt_id, $taxonomy = '' ) {
		$taxonomy = (string) $taxonomy;
		if ( self::is_category_taxonomy( $taxonomy ) ) {
			self::$queued[ self::CATEGORIES ] = true;
		}
	}

	/**
	 * @param int|int[] $meta_id   Meta ID(s).
	 * @param int       $object_id Term ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public static function watch_term_meta( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::WATCHED_META, true ) || 'wpseo_noindex' === $meta_key ) {
			$term = get_term( (int) $object_id );
			if ( $term instanceof \WP_Term ) {
				self::watch_term( $term->term_id, $term->term_taxonomy_id, $term->taxonomy );
			}
		}
	}

	/**
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public static function watch_object_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		self::watch_term( 0, 0, $taxonomy );
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private static function is_category_taxonomy( $taxonomy ) {
		return Data_Keys::taxonomy( 'category' ) === (string) $taxonomy;
	}

	/**
	 * @return void
	 */
	public static function clear_queued() {
		if ( ! self::$queued || ! class_exists( '\RankMath\Sitemap\Cache' ) ) {
			self::$queued = array();
			return;
		}
		$names        = array_keys( self::$queued );
		self::$queued = array();
		\RankMath\Sitemap\Cache::invalidate_storage( '1' );
		foreach ( $names as $name ) {
			\RankMath\Sitemap\Cache::invalidate_storage( $name );
			self::purge_litespeed( $name );
		}
		do_action( 'litespeed_purge_url', self::rank_math_index_url() );
	}

	/**
	 * @param string|null $type Type.
	 * @return void
	 */
	public static function invalidate_aliases( $type ) {
		static $running = false;
		if ( $running || ! is_string( $type ) || ! class_exists( '\RankMath\Sitemap\Cache' ) ) {
			return;
		}
		$names = array();
		if ( self::is_own_post_type( $type ) ) {
			$names = array( self::PRODUCTS, self::CATEGORIES );
		} elseif ( self::is_own_taxonomy( $type ) ) {
			$names = array( self::CATEGORIES );
		}
		if ( ! $names ) {
			return;
		}
		$running = true;
		foreach ( $names as $name ) {
			\RankMath\Sitemap\Cache::invalidate_storage( $name );
			self::purge_litespeed( $name );
		}
		$running = false;
	}

	/**
	 * @return void
	 */
	public static function clear_caches() {
		// Sitemap URLs and SEO plugin caches need WordPress's rewrite rules,
		// which exist from "init". Called earlier (for example by the upgrade
		// routine on plugins_loaded right after a plugin update), the purge
		// waits for init instead of failing.
		if ( ! did_action( 'init' ) || empty( $GLOBALS['wp_rewrite'] ) ) {
			if ( ! has_action( 'init', array( __CLASS__, 'clear_caches' ) ) ) {
				add_action( 'init', array( __CLASS__, 'clear_caches' ), 99 );
			}
			return;
		}
		if ( class_exists( '\RankMath\Sitemap\Cache' ) && method_exists( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) {
			\RankMath\Sitemap\Cache::invalidate_storage();
		}
		if ( class_exists( '\WPSEO_Sitemaps_Cache' ) && method_exists( '\WPSEO_Sitemaps_Cache', 'clear' ) ) {
			\WPSEO_Sitemaps_Cache::clear();
		}
		// WordPress core sitemaps have no cache to clear; LiteSpeed copies are purged below.
		$index = self::index_url();
		if ( $index ) {
			do_action( 'litespeed_purge_url', $index );
		}
		foreach ( array_keys( self::admin_defs() ) as $name ) {
			self::purge_litespeed( $name );
		}
	}

	/**
	 * @param string $name Type.
	 * @return void
	 */
	private static function purge_litespeed( $name ) {
		$url = self::url( $name );
		if ( '' !== $url ) {
			do_action( 'litespeed_purge_url', $url );
		}
	}
}
