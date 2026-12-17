<?php
/**
 * Catazilo public API (catazilo_*).
 *
 * The supported way for themes, page builders and other plugins to use
 * Catazilo. None of these functions depends on a particular theme.
 *
 * Storage identifiers (see Catazilo\Data_Keys): catazilo_product,
 * catazilo_category, catazilo_brand, catazilo_tag and catazilo_attr_*.
 * Always use catazilo_post_type(),
 * catazilo_taxonomy() and catazilo_meta_key() instead of hard-coding them.
 *
 * Also part of the public API (defined in helpers.php):
 *   catazilo_get_settings(), catazilo_get_gallery_ids(),
 *   catazilo_placeholder_url(), catazilo_get_template(),
 *   catazilo_get_template_html().
 *
 * @package Catazilo
 */

use Catazilo\Data_Keys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * ---------------------------------------------------------------------
 * Identifiers
 * ---------------------------------------------------------------------
 */

/**
 * Product post type key.
 *
 * @return string "catazilo_product".
 */
function catazilo_post_type() {
	return Data_Keys::post_type();
}

/**
 * Taxonomy key for a friendly name.
 *
 * @param string $name "category" (or "collection"), "brand" (or "vendor"), "tag", or an attribute slug such as "color".
 * @return string Taxonomy key, or '' when unknown.
 */
function catazilo_taxonomy( $name ) {
	static $aliases = array(
		'category'    => 'category',
		'categories'  => 'category',
		'collection'  => 'category',
		'collections' => 'category',
		'brand'       => 'brand',
		'brands'      => 'brand',
		'vendor'      => 'brand',
		'vendors'     => 'brand',
		'tag'         => 'tag',
		'tags'        => 'tag',
	);
	$name = sanitize_key( (string) $name );
	if ( isset( $aliases[ $name ] ) ) {
		return Data_Keys::taxonomy( $aliases[ $name ] );
	}
	if ( '' !== $name && Catazilo\Attribute_Registry::get( $name ) ) {
		return Catazilo\Attribute_Registry::taxonomy( $name );
	}
	return '';
}

/**
 * Taxonomy key of an attribute slug, whether or not the attribute exists.
 *
 * @param string $slug Attribute slug.
 * @return string
 */
function catazilo_attribute_taxonomy( $slug ) {
	return Data_Keys::attribute_taxonomy( $slug );
}

/**
 * Post meta key used by Catazilo.
 *
 * @param string $key sku, gallery_ids, attribute_visibility, source_product, woo_details, demo_example or drafted_as_duplicate.
 * @return string
 */
function catazilo_meta_key( $key ) {
	return Data_Keys::post_meta( (string) $key );
}

/**
 * Term meta key used by Catazilo categories.
 *
 * @param string $key image_id, order or smart_tags.
 * @return string
 */
function catazilo_term_meta_key( $key ) {
	return Data_Keys::term_meta( (string) $key );
}

/**
 * Registered image size name.
 *
 * @param string $key card or gallery.
 * @return string
 */
function catazilo_image_size( $key ) {
	return Data_Keys::image_size( (string) $key );
}

/**
 * Whether a post is a Catazilo product.
 *
 * @param int|WP_Post|null $post Post (default: current).
 * @return bool
 */
function catazilo_is_product( $post = null ) {
	return catazilo_post_type() === get_post_type( $post );
}

/**
 * Whether the current visitor may see a product: published (publicly
 * viewable), or readable by the current user (private products, previews).
 *
 * @param int|\WP_Post $post Product.
 * @return bool
 */
function catazilo_product_is_visible( $post ) {
	$post = get_post( $post );
	if ( ! $post instanceof \WP_Post || catazilo_post_type() !== $post->post_type ) {
		return false;
	}
	return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
}

/**
 * Whether a product's content (descriptions, images, specifications, terms,
 * SKU) may be shown to the current visitor: the product is visible and no
 * password is required (or the visitor has entered it).
 *
 * @param int|\WP_Post $post Product.
 * @return bool
 */
function catazilo_product_content_visible( $post ) {
	$post = get_post( $post );
	return $post instanceof \WP_Post && catazilo_product_is_visible( $post ) && ! post_password_required( $post );
}

/*
 * ---------------------------------------------------------------------
 * Products
 * ---------------------------------------------------------------------
 */

/**
 * Attribute definitions (slug => name, slug, filter_label, visible, filterable, position).
 *
 * @return array<string, array<string, mixed>>
 */
function catazilo_get_attributes() {
	return Catazilo\Attribute_Registry::all();
}

/**
 * Post statuses the current visitor may request in a product list query.
 *
 * Capability alone is not enough for drafts: catazilo_get_products() also
 * scopes draft/pending/future to the current author unless the user can
 * edit_others_posts. That stops edit_posts users from enumerating other
 * authors' drafts via search totals (X-WP-Total).
 *
 * @param string|string[] $requested Requested status(es); "any" for every readable status.
 * @return string[]
 */
function catazilo_readable_statuses( $requested ) {
	$requested = is_array( $requested ) ? $requested : explode( ',', (string) $requested );
	$requested = array_values( array_filter( array_map( 'sanitize_key', array_map( 'trim', array_map( 'strval', $requested ) ) ) ) );
	if ( ! $requested ) {
		return array( 'publish' );
	}
	if ( in_array( 'any', $requested, true ) ) {
		$requested = array( 'publish', 'private', 'draft', 'pending', 'future' );
	}
	$allowed = array();
	foreach ( $requested as $status ) {
		if ( 'publish' === $status ) {
			$allowed[] = $status;
			continue;
		}
		if ( 'private' === $status && current_user_can( 'read_private_posts' ) ) {
			$allowed[] = $status;
			continue;
		}
		// Object-level read still applies per post; list queries also author-scope these.
		if ( in_array( $status, array( 'draft', 'pending', 'future' ), true ) && current_user_can( 'edit_posts' ) ) {
			$allowed[] = $status;
		}
	}
	return $allowed ? array_values( array_unique( $allowed ) ) : array( 'publish' );
}

/**
 * Non-public statuses that must be limited to the current user's own posts
 * unless they can edit others' posts.
 *
 * @param string[] $statuses Statuses already allowed by catazilo_readable_statuses().
 * @return string[]
 */
function catazilo_author_scoped_statuses( $statuses ) {
	$statuses = array_map( 'strval', (array) $statuses );
	if ( current_user_can( 'edit_others_posts' ) ) {
		return array();
	}
	return array_values( array_intersect( $statuses, array( 'draft', 'pending', 'future' ) ) );
}

/**
 * SQL WHERE fragment so publish (and other open statuses) stay global while
 * draft/pending/future are limited to the current author.
 *
 * @param string    $where Existing WHERE clause.
 * @param \WP_Query $query Query.
 * @return string
 */
function catazilo_filter_author_status_where( $where, $query ) {
	global $wpdb;
	if ( ! $query instanceof WP_Query ) {
		return $where;
	}
	$scope = $query->get( 'catazilo_author_status_scope' );
	if ( ! is_array( $scope ) || empty( $scope['user_id'] ) ) {
		return $where;
	}
	$user_id = (int) $scope['user_id'];
	$own     = array_values( array_filter( array_map( 'sanitize_key', (array) ( $scope['own_statuses'] ?? array() ) ) ) );
	$open    = array_values( array_filter( array_map( 'sanitize_key', (array) ( $scope['open_statuses'] ?? array() ) ) ) );
	$parts   = array();

	/*
	 * Bind statuses with $wpdb->prepare() and a count-driven IN (%s,%s,...) list.
	 * Placeholders are built inline (not as a pre-prepared SQL fragment) so WPCS
	 * PreparedSQL.InterpolatedNotPrepared stays clean while results stay identical.
	 */
	if ( $open ) {
		$parts[] = $wpdb->prepare(
			"{$wpdb->posts}.post_status IN (" . implode( ',', array_fill( 0, count( $open ), '%s' ) ) . ')',
			$open
		);
	}
	if ( $own && $user_id > 0 ) {
		$parts[] = $wpdb->prepare(
			"({$wpdb->posts}.post_author = %d AND {$wpdb->posts}.post_status IN (" . implode( ',', array_fill( 0, count( $own ), '%s' ) ) . '))',
			array_merge( array( $user_id ), $own )
		);
	}
	if ( $parts ) {
		$where .= ' AND (' . implode( ' OR ', $parts ) . ')';
	}
	return $where;
}

/**
 * Query products.
 *
 * @param array<string, mixed> $args {
 *     Optional.
 *     @type int          $limit      Products per page; -1 for all. Default: the catalog setting.
 *     @type int          $paged      Page number.
 *     @type string|array $category   Category slug(s); child categories are included.
 *     @type string|array $brand      Brand slug(s).
 *     @type string|array $tag        Tag slug(s).
 *     @type string|array $color      Shortcut for attributes['color'].
 *     @type array        $attributes Attribute slug => value slug(s), e.g. array( 'thickness' => '12-mm' ).
 *     @type int[]        $ids        Specific product IDs (kept in this order).
 *     @type string       $orderby    Sort key from the catalog (e.g. date_desc, title_asc). Default: the catalog setting.
 *     @type string       $search     Search text (title, descriptions, SKU, tags and attribute values).
 *     @type string|array $status     Post status(es). Default "publish". Other statuses are only
 *                                    returned to users allowed to read them; "any" means all readable ones.
 * }
 * Several slugs for one key match any of them; different keys must all match.
 * @return WP_Query
 */
function catazilo_get_products( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'limit'      => 0,
			'paged'      => 0,
			'category'   => '',
			'brand'      => '',
			'tag'        => '',
			'color'      => '',
			'attributes' => array(),
			'ids'        => array(),
			'orderby'    => '',
			'search'     => '',
			'status'     => 'publish',
		)
	);

	$slugs = static function ( $value ) {
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		return array_values( array_filter( array_map( 'sanitize_title', array_map( 'trim', array_map( 'strval', $list ) ) ) ) );
	};

	$attributes = (array) $args['attributes'];
	if ( '' !== $args['color'] && array() !== $args['color'] ) {
		$attributes['color'] = $args['color'];
	}

	$tax_query = array();
	foreach ( array( 'category', 'brand', 'tag' ) as $key ) {
		$terms = $slugs( $args[ $key ] );
		if ( $terms ) {
			$tax_query[] = array(
				'taxonomy'         => Data_Keys::taxonomy( $key ),
				'field'            => 'slug',
				'terms'            => $terms,
				'include_children' => 'category' === $key,
			);
		}
	}
	foreach ( $attributes as $slug => $values ) {
		$terms = $slugs( $values );
		if ( ! $terms ) {
			continue;
		}
		// An unknown attribute still filters (and matches nothing) instead of being ignored.
		$tax_query[] = array(
			'taxonomy' => Data_Keys::attribute_taxonomy( (string) $slug ),
			'field'    => 'slug',
			'terms'    => $terms,
		);
	}

	$statuses = catazilo_readable_statuses( $args['status'] );
	$query_args = array(
		'post_type'           => catazilo_post_type(),
		'post_status'         => $statuses,
		'has_password'        => false,
		'ignore_sticky_posts' => true,
	);

	// Draft/pending/future: edit_posts is not enough to list other authors' work.
	// Scope those statuses to the current user unless they can edit_others_posts.
	$own_statuses = catazilo_author_scoped_statuses( $statuses );
	if ( $own_statuses ) {
		$open_statuses = array_values( array_diff( $statuses, $own_statuses ) );
		$user_id       = get_current_user_id();
		if ( ! $open_statuses ) {
			// Only non-public statuses: author= is enough and keeps found_posts honest.
			$query_args['author'] = max( 0, (int) $user_id );
		} elseif ( $user_id > 0 ) {
			$query_args['catazilo_author_status_scope'] = array(
				'user_id'       => (int) $user_id,
				'own_statuses'  => $own_statuses,
				'open_statuses' => $open_statuses,
			);
		} else {
			// Logged-out users never receive draft/pending/future from readable_statuses,
			// but if they somehow do, drop them so totals stay public-only.
			$query_args['post_status'] = $open_statuses ? $open_statuses : array( 'publish' );
		}
	}

	// Ordering and page size follow the catalog settings, like the plugin's own grids.
	$settings   = catazilo_get_settings();
	$sort       = '' !== $args['orderby'] && isset( catazilo_sort_options()[ $args['orderby'] ] ) ? $args['orderby'] : $settings['default_sort'];
	$query_args = array_merge( $query_args, catazilo_sort_query_args( $sort ) );

	$limit                        = (int) $args['limit'];
	$query_args['posts_per_page'] = -1 === $limit ? -1 : catazilo_products_per_page( max( 0, $limit ) );

	$ids = catazilo_sanitize_id_list( $args['ids'] );
	if ( $ids ) {
		$query_args['post__in']       = $ids;
		$query_args['orderby']        = 'post__in';
		$query_args['posts_per_page'] = count( $ids );
	}
	if ( (int) $args['paged'] > 1 ) {
		$query_args['paged'] = (int) $args['paged'];
	}
	if ( '' !== trim( (string) $args['search'] ) ) {
		$query_args['s']                      = sanitize_text_field( (string) $args['search'] );
		$query_args['catazilo_extend_search'] = true;
	}
	if ( $tax_query ) {
		$query_args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
	}

	/**
	 * Filters catazilo_get_products() query arguments.
	 *
	 * @param array<string, mixed> $query_args WP_Query arguments.
	 * @param array<string, mixed> $args       Arguments passed to catazilo_get_products().
	 */
	$query_args = apply_filters( 'catazilo_get_products_args', $query_args, $args );

	$needs_where = ! empty( $query_args['catazilo_author_status_scope'] );
	if ( $needs_where ) {
		add_filter( 'posts_where', 'catazilo_filter_author_status_where', 10, 2 );
	}
	$query = new WP_Query( $query_args );
	if ( $needs_where ) {
		remove_filter( 'posts_where', 'catazilo_filter_author_status_where', 10 );
	}
	return $query;
}

/**
 * Product grid HTML using the plugin's own cards, styles and quick view.
 *
 * @param array<string, mixed>|WP_Query $query   catazilo_get_products() arguments, or a WP_Query of products.
 * @param array<string, mixed>          $display Optional: columns, show_image, show_excerpt, show_category, show_toolbar.
 * @return string
 */
function catazilo_render_products( $query = array(), $display = array() ) {
	if ( ! $query instanceof WP_Query ) {
		$query = catazilo_get_products( (array) $query );
	}
	catazilo_enqueue_frontend( false, ! empty( $display['show_toolbar'] ) );
	return Catazilo\Product_Presenter::grid( $query, (array) $display );
}

/**
 * One product summary card (image, title, short description, specifications).
 *
 * @param int                  $product_id Product ID.
 * @param array<string, mixed> $display    Optional: show_image, show_excerpt, show_specs.
 * @return string
 */
function catazilo_render_product( $product_id, $display = array() ) {
	catazilo_enqueue_frontend( false );
	return Catazilo\Product_Presenter::single_embed( absint( $product_id ), (array) $display );
}

/**
 * Category tiles.
 *
 * @param array<string, mixed> $args Optional: parent, show_children, show_image, show_count, columns, hide_empty.
 * @return string
 */
function catazilo_render_categories( $args = array() ) {
	catazilo_enqueue_frontend();
	return Catazilo\Product_Presenter::categories( (array) $args );
}

/**
 * All product images: the featured image first, then the gallery, without repeats.
 *
 * @param int $product_id Product ID.
 * @return int[]
 */
function catazilo_get_image_ids( $product_id ) {
	return catazilo_get_slide_ids( $product_id );
}

/**
 * Deepest assigned category.
 *
 * @param int $product_id Product ID.
 * @return WP_Term|null
 */
function catazilo_get_primary_category( $product_id ) {
	return catazilo_primary_category( $product_id );
}

/**
 * Terms of a product for a friendly taxonomy name.
 *
 * @param int    $product_id Product ID.
 * @param string $name       "category", "brand", "tag" or an attribute slug.
 * @return WP_Term[]
 */
function catazilo_get_terms( $product_id, $name ) {
	$taxonomy = catazilo_taxonomy( $name );
	if ( '' === $taxonomy ) {
		return array();
	}
	$terms = get_the_terms( $product_id, $taxonomy );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms : array();
}

/**
 * Brands of a product.
 *
 * @param int $product_id Product ID.
 * @return WP_Term[]
 */
function catazilo_get_brands( $product_id ) {
	return catazilo_get_terms( $product_id, 'brand' );
}

/**
 * Brands of a product (alias of catazilo_get_brands()).
 *
 * @param int $product_id Product ID.
 * @return WP_Term[]
 */
function catazilo_get_product_brands( $product_id ) {
	return catazilo_get_brands( $product_id );
}

/**
 * Categories of a product.
 *
 * @param int $product_id Product ID.
 * @return WP_Term[]
 */
function catazilo_get_product_categories( $product_id ) {
	return catazilo_get_terms( $product_id, 'category' );
}

/**
 * Tags of a product.
 *
 * @param int $product_id Product ID.
 * @return WP_Term[]
 */
function catazilo_get_product_tags( $product_id ) {
	return catazilo_get_terms( $product_id, 'tag' );
}

/**
 * Attribute values of a product.
 *
 * @param int  $product_id   Product ID.
 * @param bool $visible_only Only attributes shown on the product page.
 * @return array<string, array{name: string, slug: string, taxonomy: string, visible: bool, filterable: bool, terms: WP_Term[], values: string[]}>
 */
function catazilo_get_product_attributes( $product_id, $visible_only = false ) {
	$product_id = absint( $product_id );
	$out        = array();
	foreach ( Catazilo\Attribute_Registry::all() as $slug => $attribute ) {
		$visible = Catazilo\Attribute_Registry::is_visible_for_product( $product_id, $attribute );
		if ( $visible_only && ! $visible ) {
			continue;
		}
		$taxonomy = Catazilo\Attribute_Registry::taxonomy( $slug );
		$terms    = taxonomy_exists( $taxonomy ) ? get_the_terms( $product_id, $taxonomy ) : array();
		if ( ! $terms || is_wp_error( $terms ) ) {
			continue;
		}
		$out[ $slug ] = array(
			'name'       => (string) $attribute['name'],
			'slug'       => (string) $slug,
			'taxonomy'   => $taxonomy,
			'visible'    => $visible,
			'filterable' => ! empty( $attribute['filterable'] ),
			'terms'      => $terms,
			'values'     => wp_list_pluck( $terms, 'name' ),
		);
	}
	return $out;
}

/**
 * Specification rows shown on the product page (visible attributes only).
 *
 * @param int $product_id Product ID.
 * @return array<int, array{label: string, value: string}>
 */
function catazilo_get_specifications( $product_id ) {
	return Catazilo\Product_Presenter::specification_rows( $product_id );
}

/**
 * Product SKU.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function catazilo_get_sku( $product_id ) {
	return (string) get_post_meta( absint( $product_id ), catazilo_meta_key( 'sku' ), true );
}

/**
 * Site-specific label: "collection", "collection_singular", "vendor" (brand) or "vendor_singular".
 *
 * @param string $kind Label kind ("brand" and "category" are accepted too).
 * @return string
 */
function catazilo_label( $kind ) {
	$aliases = array(
		'category'          => 'collection',
		'category_singular' => 'collection_singular',
		'brand'             => 'vendor',
		'brand_singular'    => 'vendor_singular',
	);
	$kind = (string) $kind;
	return catazilo_catalog_label( $aliases[ $kind ] ?? $kind );
}

/**
 * Load the plugin's frontend CSS/JS (needed only for markup printed outside its shortcodes, blocks and templates).
 *
 * @param bool $gallery Gallery and image viewer scripts.
 * @param bool $filters Catalog filter scripts.
 * @return void
 */
function catazilo_enqueue_assets( $gallery = false, $filters = false ) {
	catazilo_enqueue_frontend( $gallery, $filters );
}
