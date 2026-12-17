<?php
/**
 * REST API: catazilo/v1.
 *
 * Products and categories are also available through the core wp/v2
 * endpoints (see Data_Keys::rest_base()).
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog REST endpoints.
 */
class Rest_Controller {
	const NAMESPACE_V1 = 'catazilo/v1';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/attributes',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'attributes' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'products' ),
				/*
				 * Public listing is intentional: unauthenticated callers only
				 * receive published, non-password products. Status filtering and
				 * author scoping live in catazilo_get_products() /
				 * catazilo_readable_statuses() so edit_posts alone cannot
				 * enumerate other authors' drafts via X-WP-Total.
				 */
				'permission_callback' => '__return_true',
				'args'                => self::product_args(),
			)
		);
	}

	/**
	 * Whether the current user may read catalog metadata.
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Query parameters of GET /products.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function product_args() {
		return array(
			'category' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'brand'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'tag'      => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'color'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'include'  => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'search'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'  => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'   => array(
				'type'              => 'string',
				'default'           => 'publish',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 12,
				'minimum' => 1,
				'maximum' => 100,
			),
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
		);
	}

	/**
	 * GET /attributes: global attribute definitions.
	 *
	 * @return \WP_REST_Response
	 */
	public static function attributes() {
		return rest_ensure_response( array_values( Attribute_Registry::all() ) );
	}

	/**
	 * Whether the current user may see this product in the public REST list.
	 *
	 * Uses object-level read_post (map_meta_cap) so Author/Contributor cannot
	 * read another author's draft/private product. Password-protected posts are
	 * never listed here (query also sets has_password => false).
	 *
	 * @param \WP_Post $post Product post.
	 * @return bool
	 */
	public static function can_view_product( $post ) {
		if ( ! $post instanceof \WP_Post || catazilo_post_type() !== $post->post_type ) {
			return false;
		}
		/*
		 * Published, non-password products are public. Do not require
		 * current_user_can( 'read_post' ) first: logged-out visitors have no
		 * `read` capability, so that check falsely hides public catalog items.
		 * Object-level read_post still gates private/draft/pending/future.
		 */
		if ( is_post_publicly_viewable( $post ) ) {
			return ! post_password_required( $post );
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return false;
		}
		if ( ! catazilo_product_is_visible( $post ) ) {
			return false;
		}
		if ( post_password_required( $post ) ) {
			return false;
		}
		return true;
	}

	/**
	 * GET /products: products with images, terms and specifications. Any other
	 * query parameter that is an attribute slug filters by that attribute
	 * (e.g. ?thickness=12-mm).
	 *
	 * Pagination headers reflect only posts the requester may access.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function products( $request ) {
		$attributes = array();
		foreach ( $request->get_query_params() as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) && 'color' !== $key && Attribute_Registry::get( sanitize_title( $key ) ) ) {
				$attributes[ sanitize_title( $key ) ] = (string) $value;
			}
		}

		// Unauthenticated and subscribers: force public published products only.
		$status = (string) $request['status'];
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			$status = 'publish';
		}

		$query = catazilo_get_products(
			array(
				'limit'      => (int) $request['per_page'],
				'paged'      => (int) $request['page'],
				'category'   => (string) $request['category'],
				'brand'      => (string) $request['brand'],
				'tag'        => (string) $request['tag'],
				'color'      => (string) $request['color'],
				'attributes' => $attributes,
				'ids'        => (string) $request['include'],
				'search'     => (string) $request['search'],
				'orderby'    => sanitize_key( (string) $request['orderby'] ),
				'status'     => $status,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! self::can_view_product( $post ) ) {
				continue;
			}
			$items[] = self::prepare_product( $post );
		}

		/*
		 * found_posts comes from the author-scoped query. Defense in depth: if
		 * any row failed can_view_product (should not happen), do not invent a
		 * larger total — use the smaller of query total and returned page size
		 * only when the entire result set was filtered away on this page.
		 */
		$total       = (int) $query->found_posts;
		$total_pages = (int) $query->max_num_pages;
		$skipped     = count( $query->posts ) - count( $items );
		if ( $skipped > 0 && count( $items ) === 0 && $total > 0 ) {
			// Avoid advertising inaccessible matches when the page was emptied.
			$total       = 0;
			$total_pages = 0;
		}

		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', (string) max( 0, $total ) );
		$response->header( 'X-WP-TotalPages', (string) max( 0, $total_pages ) );
		return $response;
	}

	/**
	 * One product as returned by GET /products.
	 *
	 * Restricted metadata (raw status for non-editors, password hints, private
	 * descriptions) is omitted. Descriptions are kses'd; status is only shown
	 * when the user can edit that product.
	 *
	 * @param \WP_Post $post Product.
	 * @return array<string, mixed>
	 */
	public static function prepare_product( $post ) {
		$image = static function ( $id, $size ) {
			$src = wp_get_attachment_image_src( $id, $size );
			return $src ? array(
				'id'     => (int) $id,
				'url'    => esc_url_raw( $src[0] ),
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => sanitize_text_field( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
			) : null;
		};
		$terms = static function ( $product_id, $name ) {
			return array_map(
				static function ( $term ) {
					return array(
						'id'   => (int) $term->term_id,
						'name' => sanitize_text_field( $term->name ),
						'slug' => sanitize_title( $term->slug ),
					);
				},
				catazilo_get_terms( $product_id, $name )
			);
		};
		$gallery = array();
		foreach ( catazilo_get_gallery_ids( $post->ID ) as $attachment_id ) {
			$entry = $image( $attachment_id, 'large' );
			if ( $entry ) {
				$gallery[] = $entry;
			}
		}
		$featured = (int) get_post_thumbnail_id( $post );
		$can_edit = current_user_can( 'edit_post', $post->ID );

		$data = array(
			'id'                => (int) $post->ID,
			'title'             => sanitize_text_field( get_the_title( $post ) ),
			'slug'              => sanitize_title( $post->post_name ),
			'link'              => esc_url_raw( (string) get_permalink( $post ) ),
			'sku'               => sanitize_text_field( catazilo_get_sku( $post->ID ) ),
			'short_description' => catazilo_format_rich_text( (string) $post->post_excerpt ),
			'featured_image'    => $featured ? $image( $featured, 'large' ) : null,
			'gallery'           => $gallery,
			'categories'        => $terms( $post->ID, 'category' ),
			'brands'            => $terms( $post->ID, 'brand' ),
			'tags'              => $terms( $post->ID, 'tag' ),
			'specifications'    => self::prepare_specifications( $post->ID ),
		);

		if ( $can_edit ) {
			$data['status'] = sanitize_key( $post->post_status );
		}

		return $data;
	}

	/**
	 * Sanitize specification rows for REST output.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int, array<string, string>>
	 */
	private static function prepare_specifications( $product_id ) {
		$rows = catazilo_get_specifications( $product_id );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = array(
				'label' => sanitize_text_field( (string) ( $row['label'] ?? $row['name'] ?? '' ) ),
				'value' => sanitize_text_field( (string) ( $row['value'] ?? '' ) ),
			);
		}
		return $out;
	}
}
