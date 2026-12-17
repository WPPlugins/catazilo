<?php
/**
 * Product categories and tags.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers catalog taxonomies.
 */
class Product_Taxonomies {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_term_meta' ), 11 );
		add_filter( 'term_link', array( __CLASS__, 'filter_link' ), 10, 3 );
		// Admin lists of brands, categories, tags and attribute values: natural
		// A–Z / numeric order (4 mm, 4.5 mm, 10 mm) instead of plain text order.
		add_filter( 'get_terms_args', array( __CLASS__, 'admin_natural_args' ), 20, 2 );
		add_filter( 'get_terms', array( __CLASS__, 'admin_natural_sort' ), 20, 4 );
		add_filter( 'get_the_terms', array( __CLASS__, 'admin_natural_post_terms' ), 20, 3 );
	}

	/**
	 * A product's own terms (for example several brands in the Products list
	 * columns) in natural order in the admin.
	 *
	 * @param mixed  $terms    Terms, false or WP_Error.
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return mixed
	 */
	public static function admin_natural_post_terms( $terms, $post_id, $taxonomy ) {
		unset( $post_id );
		if ( ! is_admin() || ! is_array( $terms ) || count( $terms ) < 2 || ! self::is_own_taxonomy( $taxonomy ) ) {
			return $terms;
		}
		return Filter_Sidebar::sort_terms( $terms, 'asc' );
	}

	/**
	 * Whether a taxonomy belongs to Catazilo.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private static function is_own_taxonomy( $taxonomy ) {
		$taxonomy = (string) $taxonomy;
		if ( in_array( $taxonomy, array_values( Data_Keys::taxonomies() ), true ) ) {
			return true;
		}
		$prefix = (string) Data_Keys::attribute_prefix();
		return '' !== $prefix && 0 === strpos( $taxonomy, $prefix );
	}

	/**
	 * Whether a term query is an admin list that should be sorted naturally:
	 * only Catazilo taxonomies, ordered by name, returning term objects.
	 *
	 * @param array<string, mixed> $args       Query arguments.
	 * @param string[]             $taxonomies Taxonomies.
	 * @return bool
	 */
	private static function wants_natural( $args, $taxonomies ) {
		if ( ! is_admin() || empty( $taxonomies ) ) {
			return false;
		}
		foreach ( (array) $taxonomies as $taxonomy ) {
			if ( ! self::is_own_taxonomy( $taxonomy ) ) {
				return false;
			}
		}
		$orderby = isset( $args['orderby'] ) ? strtolower( (string) $args['orderby'] ) : 'name';
		$fields  = isset( $args['fields'] ) ? (string) $args['fields'] : 'all';
		return in_array( $orderby, array( 'name', '' ), true ) && in_array( $fields, array( 'all', 'all_with_object_id' ), true ) && empty( $args['include'] ) && empty( $args['meta_key'] );
	}

	/**
	 * Paged admin lists (for example Brands, Tags or an attribute's values in
	 * Catazilo → Brands) are fetched whole, sorted, then cut to the page,
	 * so the order is correct across pages and not only within one page.
	 *
	 * @param array<string, mixed> $args       Query arguments.
	 * @param string[]             $taxonomies Taxonomies.
	 * @return array<string, mixed>
	 */
	public static function admin_natural_args( $args, $taxonomies ) {
		if ( ! self::wants_natural( $args, $taxonomies ) ) {
			return $args;
		}
		$number = isset( $args['number'] ) ? absint( $args['number'] ) : 0;
		if ( $number > 0 ) {
			$args['catazilo_page'] = array(
				'number' => $number,
				'offset' => isset( $args['offset'] ) ? absint( $args['offset'] ) : 0,
			);
			$args['number'] = 0;
			$args['offset'] = 0;
		}
		return $args;
	}

	/**
	 * Natural A–Z / numeric order (descending when the list asks for it).
	 *
	 * @param array<int, mixed>    $terms      Terms.
	 * @param string[]             $taxonomies Taxonomies.
	 * @param array<string, mixed> $args       Query arguments.
	 * @param \WP_Term_Query|null  $query      Query.
	 * @return array<int, mixed>
	 */
	public static function admin_natural_sort( $terms, $taxonomies, $args, $query = null ) {
		unset( $query );
		if ( ! is_array( $terms ) || ! self::wants_natural( $args, $taxonomies ) ) {
			return $terms;
		}
		$objects = array_filter(
			$terms,
			static function ( $term ) {
				return $term instanceof \WP_Term;
			}
		);
		if ( count( $objects ) === count( $terms ) && count( $terms ) > 1 ) {
			$terms = Filter_Sidebar::sort_terms( $terms, isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ? 'desc' : 'asc' );
		}
		if ( ! empty( $args['catazilo_page'] ) && is_array( $args['catazilo_page'] ) ) {
			$terms = array_slice( $terms, (int) $args['catazilo_page']['offset'], (int) $args['catazilo_page']['number'] );
		}
		return $terms;
	}

	/**
	 * Register category and tag taxonomies.
	 *
	 * @return void
	 */
	public static function register() {
		$bases = catazilo_public_bases();

		register_taxonomy(
			catazilo_taxonomy( 'tag' ),
			array( catazilo_post_type() ),
			array(
				'labels'             => array(
					'name'          => __( 'Tags', 'catazilo' ),
					'singular_name' => __( 'Tag', 'catazilo' ),
					'search_items'  => __( 'Search Tags', 'catazilo' ),
					'all_items'     => __( 'All Tags', 'catazilo' ),
					'edit_item'     => __( 'Edit Tag', 'catazilo' ),
					'update_item'   => __( 'Update Tag', 'catazilo' ),
					'add_new_item'  => __( 'Add New Tag', 'catazilo' ),
					'new_item_name' => __( 'New Tag Name', 'catazilo' ),
					'menu_name'     => __( 'Tags', 'catazilo' ),
					'not_found'     => __( 'No tags found.', 'catazilo' ),
					'popular_items' => __( 'Popular Tags', 'catazilo' ),
				),
				'public'             => false,
				'publicly_queryable' => false,
				'hierarchical'       => false,
				'show_ui'            => true,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => false,
				'show_in_rest'       => true,
				'rest_base'          => Data_Keys::rest_base( 'tag' ),
				'rewrite'            => false,
				'query_var'          => false,
				'capabilities'       => array(
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'manage_categories',
					'delete_terms' => 'manage_categories',
					'assign_terms' => 'edit_posts',
				),
			)
		);

		self::register_filter_taxonomy(
			catazilo_taxonomy( 'brand' ),
			array(
				'name'          => catazilo_catalog_label( 'vendor' ),
				'singular_name' => catazilo_catalog_label( 'vendor_singular' ),
				'search_items'  => __( 'Search Brands', 'catazilo' ),
				'all_items'     => __( 'All Brands', 'catazilo' ),
				'edit_item'     => __( 'Edit Brand', 'catazilo' ),
				'update_item'   => __( 'Update Brand', 'catazilo' ),
				'add_new_item'  => __( 'Add New Brand', 'catazilo' ),
				'new_item_name' => __( 'New Brand Name', 'catazilo' ),
				'menu_name'     => catazilo_catalog_label( 'vendor' ),
				'not_found'     => __( 'No brands found.', 'catazilo' ),
			),
			Data_Keys::rest_base( 'brand' ),
			array(
				// Checkbox list instead of the tag-style text box.
				'meta_box_cb'          => array( __NAMESPACE__ . '\\Brand_Selector', 'render' ),
				'meta_box_sanitize_cb' => array( __NAMESPACE__ . '\\Brand_Selector', 'sanitize' ),
			)
		);

		register_taxonomy(
			catazilo_taxonomy( 'category' ),
			array( catazilo_post_type() ),
			array(
				'labels'             => array(
					'name'              => catazilo_catalog_label( 'collection' ),
					'singular_name'     => catazilo_catalog_label( 'collection_singular' ),
					'search_items'      => __( 'Search Categories', 'catazilo' ),
					'all_items'         => __( 'All Categories', 'catazilo' ),
					'parent_item'       => __( 'Parent Category', 'catazilo' ),
					'parent_item_colon' => __( 'Parent Category:', 'catazilo' ),
					'edit_item'         => __( 'Edit Category', 'catazilo' ),
					'update_item'       => __( 'Update Category', 'catazilo' ),
					'add_new_item'      => __( 'Add New Category', 'catazilo' ),
					'new_item_name'     => __( 'New Category Name', 'catazilo' ),
					'menu_name'         => catazilo_catalog_label( 'collection' ),
					'not_found'         => __( 'No categories found.', 'catazilo' ),
					'view_item'         => __( 'View Category', 'catazilo' ),
				),
				'public'             => true,
				'publicly_queryable' => true,
				'hierarchical'       => true,
				'show_ui'            => true,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => true,
				'show_in_rest'       => true,
				'rest_base'          => Data_Keys::rest_base( 'category' ),
				'show_in_menu'       => false,
				'rewrite'            => array(
					'slug'         => $bases['category'],
					'with_front'   => false,
					'hierarchical' => true,
				),
				'query_var'          => catazilo_taxonomy( 'category' ),
				'capabilities'       => array(
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'manage_categories',
					'delete_terms' => 'manage_categories',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	}

	/**
	 * Register a taxonomy that visitors filter, without its own public address.
	 *
	 * @param string                $taxonomy  Taxonomy name.
	 * @param array<string, string> $labels    Labels.
	 * @param string                $rest_base REST base.
	 * @param array<string, mixed>  $extra     Extra registration arguments.
	 * @return void
	 */
	private static function register_filter_taxonomy( $taxonomy, $labels, $rest_base, $extra = array() ) {
		register_taxonomy(
			$taxonomy,
			array( catazilo_post_type() ),
			$extra + array(
				'labels'             => $labels,
				'public'             => false,
				'publicly_queryable' => false,
				'hierarchical'       => false,
				'show_ui'            => true,
				// Keep taxonomy management screens but avoid duplicate Products menu links.
				'show_in_menu'       => false,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => false,
				'show_in_rest'       => true,
				'rest_base'          => $rest_base,
				'rewrite'            => false,
				'query_var'          => false,
				'capabilities'       => array(
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'manage_categories',
					'delete_terms' => 'manage_categories',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	}

	/**
	 * Point tag, brand, and collection links at the catalog filter instead of a term address.
	 *
	 * @param string       $url      Term link.
	 * @param \WP_Term|int $term     Term.
	 * @param string       $taxonomy Taxonomy name.
	 * @return string
	 */
	public static function filter_link( $url, $term, $taxonomy ) {
		if ( ! $term instanceof \WP_Term ) {
			return $url;
		}
		$map = array(
			catazilo_taxonomy( 'tag' )   => 'cz_tag',
			catazilo_taxonomy( 'brand' ) => 'cz_brand',
		);
		if ( ! isset( $map[ $taxonomy ] ) ) {
			return $url;
		}
		return catazilo_catalog_filter_url( array( $map[ $taxonomy ] => $term->slug ) );
	}

	/**
	 * Term meta for category images and display order.
	 *
	 * @return void
	 */
	public static function register_term_meta() {
		self::register_collection_meta( catazilo_taxonomy( 'category' ) );
	}

	/**
	 * Image, order, and smart-tag meta for a collection-style taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return void
	 */
	private static function register_collection_meta( $taxonomy ) {
		register_term_meta(
			$taxonomy,
			catazilo_term_meta_key( 'image_id' ),
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => static function ( $value ) {
					$id = absint( $value );
					if ( ! $id ) {
						return 0;
					}
					return wp_attachment_is_image( $id ) ? $id : 0;
				},
				'auth_callback'     => static function ( $allowed, $meta_key, $term_id ) {
					unset( $allowed, $meta_key, $term_id );
					return current_user_can( 'manage_categories' );
				},
			)
		);

		register_term_meta(
			$taxonomy,
			catazilo_term_meta_key( 'order' ),
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => static function ( $value ) {
					return absint( $value );
				},
				'auth_callback'     => static function ( $allowed, $meta_key, $term_id ) {
					unset( $allowed, $meta_key, $term_id );
					return current_user_can( 'manage_categories' );
				},
			)
		);

		register_term_meta(
			$taxonomy,
			catazilo_term_meta_key( 'smart_tags' ),
			array(
				'type'              => 'array',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => static function ( $value ) {
					return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
				},
				'auth_callback'     => static function ( $allowed, $meta_key, $term_id ) {
					unset( $allowed, $meta_key, $term_id );
					return current_user_can( 'manage_categories' );
				},
			)
		);
	}
}
