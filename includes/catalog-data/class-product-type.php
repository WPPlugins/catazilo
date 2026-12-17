<?php
/**
 * Product post type.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the catalog product post type.
 */
class Product_Type {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'require_title' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . catazilo_post_type(), array( __CLASS__, 'rest_require_title' ), 10, 2 );
	}

	/**
	 * Register the product post type.
	 *
	 * @return void
	 */
	public static function register() {
		$bases = catazilo_public_bases();

		$labels = array(
			'name'                  => __( 'Products', 'catazilo' ),
			'singular_name'         => __( 'Product', 'catazilo' ),
			'menu_name'             => __( 'Products', 'catazilo' ),
			'name_admin_bar'        => __( 'Product', 'catazilo' ),
			'add_new'               => __( 'Add New Product', 'catazilo' ),
			'add_new_item'          => __( 'Add New Product', 'catazilo' ),
			'edit_item'             => __( 'Edit Product', 'catazilo' ),
			'new_item'              => __( 'New Product', 'catazilo' ),
			'view_item'             => __( 'View Product', 'catazilo' ),
			'view_items'            => __( 'View Products', 'catazilo' ),
			'search_items'          => __( 'Search Products', 'catazilo' ),
			'not_found'             => __( 'No products found.', 'catazilo' ),
			'not_found_in_trash'    => __( 'No products found in Trash.', 'catazilo' ),
			'all_items'             => __( 'All Products', 'catazilo' ),
			'archives'              => __( 'Product Catalog', 'catazilo' ),
			'attributes'            => __( 'Product Attributes', 'catazilo' ),
			'insert_into_item'      => __( 'Insert into product', 'catazilo' ),
			'uploaded_to_this_item' => __( 'Uploaded to this product', 'catazilo' ),
			'featured_image'        => __( 'Product Featured Image', 'catazilo' ),
			'set_featured_image'    => __( 'Set product featured image', 'catazilo' ),
			'remove_featured_image' => __( 'Remove product featured image', 'catazilo' ),
			'use_featured_image'    => __( 'Use as product featured image', 'catazilo' ),
			'filter_items_list'     => __( 'Filter products', 'catazilo' ),
			'items_list_navigation' => __( 'Products list navigation', 'catazilo' ),
			'items_list'            => __( 'Products list', 'catazilo' ),
			'item_published'        => __( 'Product published.', 'catazilo' ),
			'item_updated'          => __( 'Product updated.', 'catazilo' ),
		);

		register_post_type(
			catazilo_post_type(),
			array(
				'labels'             => $labels,
				'description'        => __( 'Catalog products.', 'catazilo' ),
				'public'             => true,
				'publicly_queryable' => true,
				'show_ui'            => true,
				'show_in_menu'       => 'edit.php?post_type=' . catazilo_post_type(),
				'show_in_nav_menus'  => true,
				'show_in_admin_bar'  => true,
				'show_in_rest'       => true,
				'rest_base'          => Data_Keys::rest_base( 'post_type' ),
				'menu_position'      => 56,
				'menu_icon'          => 'dashicons-portfolio',
				'capability_type'    => 'post',
				'map_meta_cap'       => true,
				'hierarchical'       => false,
				'supports'           => array(
					'title',
					'editor',
					'excerpt',
					'thumbnail',
					'revisions',
					'page-attributes',
					'custom-fields',
					'author',
				),
				'has_archive'        => $bases['archive'],
				'rewrite'            => array(
					'slug'       => $bases['product'],
					'with_front' => false,
				),
				'query_var'          => catazilo_post_type(),
				'exclude_from_search' => false,
				'taxonomies'         => array_values( Data_Keys::taxonomies() ),
			)
		);

		$signature = $bases['archive'] . '|' . $bases['product'] . '|' . $bases['category'] . '|' . $bases['tag'];
		if ( get_option( 'catazilo_rewrite_signature' ) !== $signature ) {
			update_option( 'catazilo_rewrite_signature', $signature, false );
			update_option( 'catazilo_flush_rewrites', 1, false );
		}
	}

	/**
	 * Placeholder for the product title field.
	 *
	 * @param string   $text Placeholder.
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		if ( $post instanceof \WP_Post && catazilo_post_type() === $post->post_type ) {
			return __( 'Product name', 'catazilo' );
		}
		return $text;
	}

	/**
	 * Keep products with an empty title in draft when publishing.
	 *
	 * @param array<string, mixed> $data    Sanitized post data.
	 * @param array<string, mixed> $postarr Raw post data.
	 * @return array<string, mixed>
	 */
	public static function require_title( $data, $postarr ) {
		unset( $postarr );
		if ( catazilo_post_type() !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}

		if ( in_array( $data['post_status'], array( 'publish', 'future' ), true ) && '' === trim( (string) $data['post_title'] ) ) {
			$data['post_status'] = 'draft';
			set_transient( 'catazilo_title_error_' . get_current_user_id(), 1, 60 );
		}

		return $data;
	}

	/**
	 * Apply the same title rule to REST inserts.
	 *
	 * @param \stdClass        $prepared Prepared post.
	 * @param \WP_REST_Request $request  Request.
	 * @return \stdClass
	 */
	public static function rest_require_title( $prepared, $request ) {
		unset( $request );
		$title  = isset( $prepared->post_title ) ? trim( (string) $prepared->post_title ) : '';
		$status = isset( $prepared->post_status ) ? (string) $prepared->post_status : '';

		if ( '' === $title && in_array( $status, array( 'publish', 'future' ), true ) ) {
			$prepared->post_status = 'draft';
		}

		return $prepared;
	}
}
