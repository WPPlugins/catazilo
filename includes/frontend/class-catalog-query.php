<?php
/**
 * Catalog queries, sorting, and filters.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adjusts the main catalog query and builds safe product queries.
 */
class Catalog_Query {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'pre_get_posts', array( __CLASS__, 'pre_get_posts' ) );
		add_filter( 'posts_search', array( __CLASS__, 'extend_search' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_conflicting_filters' ) );
	}

	/**
	 * Whether the main query is a catalog screen.
	 *
	 * @param \WP_Query $query Query.
	 * @return bool
	 */
	public static function is_catalog_query( $query ) {
		return $query->is_post_type_archive( catazilo_post_type() )
			|| $query->is_tax( catazilo_taxonomy( 'category' ) )
			|| $query->is_tax( catazilo_taxonomy( 'tag' ) );
	}

	/**
	 * Apply catalog settings to the main query.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function pre_get_posts( $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return;
		}

		if ( is_admin() ) {
			if ( $query->is_search() && catazilo_post_type() === $query->get( 'post_type' ) ) {
				$query->set( 'catazilo_extend_search', true );
			}
			return;
		}

		if ( $query->is_search() ) {
			$query->set( 'catazilo_extend_search', true );
		}

		if ( ! self::is_catalog_query( $query ) ) {
			return;
		}

		$settings = catazilo_get_settings();
		$filters  = catazilo_current_filters();
		$sort     = $filters['orderby'] ? $filters['orderby'] : $settings['default_sort'];
		$order    = catazilo_sort_query_args( $sort );

		$query->set( 'posts_per_page', catazilo_products_per_page() );
		// Password-protected products are reachable only at their own address.
		$query->set( 'has_password', false );
		$query->set( 'orderby', $order['orderby'] );
		$query->set( 'order', $order['order'] );

		if ( '' !== $filters['cz_q'] ) {
			$query->set( 's', $filters['cz_q'] );
			$query->set( 'catazilo_extend_search', true );
		}

		if ( '' !== $filters['cz_sku'] ) {
			$meta_query = $query->get( 'meta_query' );
			if ( ! is_array( $meta_query ) ) {
				$meta_query = array();
			}
			$meta_query[] = array(
				'key'     => catazilo_meta_key( 'sku' ),
				'value'   => $filters['cz_sku'],
				'compare' => 'LIKE',
			);
			$query->set( 'meta_query', $meta_query );
		}

		$tax_query = $query->get( 'tax_query' );
		if ( ! is_array( $tax_query ) ) {
			$tax_query = array();
		}

		if ( $query->is_tax( catazilo_taxonomy( 'category' ) ) ) {
			$collection = get_queried_object();
			if ( $collection instanceof \WP_Term && catazilo_taxonomy( 'category' ) === $collection->taxonomy ) {
				$tax_query = array(
					array(
						'taxonomy'         => catazilo_taxonomy( 'category' ),
						'field'            => 'term_id',
						'terms'            => array( (int) $collection->term_id ),
						'include_children' => false,
					),
				);
			}
		}

		// cz_cat: category slug including its children.
		if ( '' !== $filters['cz_cat'] && ! $query->is_tax( catazilo_taxonomy( 'category' ) ) ) {
			$tax_query[] = array(
				'taxonomy'         => catazilo_taxonomy( 'category' ),
				'field'            => 'slug',
				'terms'            => $filters['cz_cat'],
				'include_children' => true,
			);
		}

		if ( ! empty( $filters['cz_tag'] ) ) {
			$tax_query[] = array(
				'taxonomy' => catazilo_taxonomy( 'tag' ),
				'field'    => 'slug',
				'terms'    => $filters['cz_tag'],
				'operator' => 'IN',
			);
		}

		if ( ! empty( $filters['cz_brand'] ) ) {
			$tax_query[] = array(
				'taxonomy' => catazilo_taxonomy( 'brand' ),
				'field'    => 'slug',
				'terms'    => $filters['cz_brand'],
				'operator' => 'IN',
			);
		}

		if ( ! empty( $filters['cz_category'] ) && ! $query->is_tax( catazilo_taxonomy( 'category' ) ) ) {
			$tax_query[] = array(
				'taxonomy' => catazilo_taxonomy( 'category' ),
				'field'    => 'slug',
				'terms'    => array( reset( $filters['cz_category'] ) ),
				'include_children' => false,
				'operator' => 'IN',
			);
		}

		foreach ( $filters['cz_attr'] as $slug => $term_slugs ) {
			$attribute = Attribute_Registry::get( $slug );
			if ( ! $attribute || empty( $attribute['filterable'] ) ) {
				continue;
			}
			$taxonomy = Attribute_Registry::taxonomy( $slug );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $term_slugs,
				'operator' => 'IN',
			);
		}

		if ( $tax_query ) {
			if ( ! isset( $tax_query['relation'] ) ) {
				$tax_query['relation'] = 'AND';
			}
			$query->set( 'tax_query', $tax_query );
		}

		/**
		 * Filters the main catalog query after plugin args are applied.
		 *
		 * @param \WP_Query $query Query.
		 */
		do_action( 'catazilo_catalog_query', $query );
	}

	/**
	 * Match catalog search against the title, descriptions, SKU, tags, and attribute values.
	 *
	 * @param string    $search Search SQL.
	 * @param \WP_Query $query  Query.
	 * @return string
	 */
	public static function extend_search( $search, $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->get( 'catazilo_extend_search' ) || ! is_string( $search ) || '' === $search ) {
			return $search;
		}

		$terms = $query->query_vars['search_terms'] ?? array();
		if ( ! is_array( $terms ) || ! $terms ) {
			return $search;
		}

		global $wpdb;
		$groups = array();
		foreach ( $terms as $term ) {
			$like      = '%' . $wpdb->esc_like( (string) $term ) . '%';
			$groups[]  = '(' . implode(
				' OR ',
				array(
					$wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", $like ),
					$wpdb->prepare( "{$wpdb->posts}.post_content LIKE %s", $like ),
					$wpdb->prepare( "{$wpdb->posts}.post_excerpt LIKE %s", $like ),
					$wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} cz_sku WHERE cz_sku.post_id = {$wpdb->posts}.ID AND cz_sku.meta_key = %s AND cz_sku.meta_value LIKE %s)", catazilo_meta_key( 'sku' ), $like ),
					$wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} cz_tr INNER JOIN {$wpdb->term_taxonomy} cz_tt ON cz_tt.term_taxonomy_id = cz_tr.term_taxonomy_id INNER JOIN {$wpdb->terms} cz_t ON cz_t.term_id = cz_tt.term_id WHERE cz_tr.object_id = {$wpdb->posts}.ID AND (cz_tt.taxonomy = %s OR cz_tt.taxonomy LIKE %s) AND cz_t.name LIKE %s)", catazilo_taxonomy( 'tag' ), $wpdb->esc_like( Data_Keys::attribute_prefix() ) . '%', $like ),
				)
			) . ')';
		}

		$built = ' AND (' . implode( ' AND ', $groups ) . ') ';
		if ( ! is_user_logged_in() ) {
			$built .= " AND ({$wpdb->posts}.post_password = '') ";
		}
		return $built;
	}

	/**
	 * Send category or tag changes to the catalog archive so filters do not conflict.
	 *
	 * @return void
	 */
	public static function redirect_conflicting_filters() {
		$filters = catazilo_current_filters();

		$current_collection = '';
		if ( is_tax( catazilo_taxonomy( 'category' ) ) ) {
			$queried = get_queried_object();
			if ( $queried instanceof \WP_Term ) {
				$current_collection = $queried->slug;
			}
		}

		$chosen = $filters['cz_category'];
		if ( isset( $_GET['cz_category_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 1 === count( $chosen ) ) {
				$only = $chosen[0];
				if ( $only !== $current_collection ) {
					$collection = get_term_by( 'slug', $only, catazilo_taxonomy( 'category' ) );
					if ( $collection instanceof \WP_Term ) {
						$filters['cz_category'] = array();
						$args                      = array();
						foreach ( array( 'cz_q', 'cz_tag', 'cz_brand', 'orderby' ) as $key ) {
							if ( ! empty( $filters[ $key ] ) ) {
								$args[ $key ] = $filters[ $key ];
							}
						}
						if ( ! empty( $filters['cz_attr'] ) ) {
							$args['cz_attr'] = $filters['cz_attr'];
						}
						$link = get_term_link( $collection );
						if ( ! is_wp_error( $link ) ) {
							wp_safe_redirect( add_query_arg( urlencode_deep( $args ), $link ) );
							exit;
						}
					}
				}
			} elseif ( is_tax( catazilo_taxonomy( 'category' ) ) && ( count( $chosen ) > 1 || ! $chosen ) ) {
				self::redirect_to_archive( $filters );
			}
		}

		if ( is_tax( catazilo_taxonomy( 'category' ) ) && '' !== $filters['cz_cat'] ) {
			$current = get_queried_object();
			if ( $current instanceof \WP_Term && $current->slug !== $filters['cz_cat'] ) {
				self::redirect_to_archive( $filters );
			}
		}

		if ( is_tax( catazilo_taxonomy( 'tag' ) ) && ! empty( $filters['cz_tag'] ) ) {
			$current = get_queried_object();
			if ( $current instanceof \WP_Term && ! in_array( $current->slug, $filters['cz_tag'], true ) ) {
				self::redirect_to_archive( $filters );
			}
		}
	}

	/**
	 * Redirect to the product archive while preserving filters.
	 *
	 * @param array<string, mixed> $filters Filter values.
	 * @return void
	 */
	private static function redirect_to_archive( $filters ) {
		$args = array();
		foreach ( array( 'cz_q', 'cz_sku', 'cz_cat', 'cz_tag', 'cz_brand', 'cz_category', 'orderby' ) as $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$args[ $key ] = $filters[ $key ];
			}
		}
		if ( ! empty( $filters['cz_attr'] ) ) {
			$args['cz_attr'] = $filters['cz_attr'];
		}

		$archive = get_post_type_archive_link( catazilo_post_type() );
		wp_safe_redirect( add_query_arg( urlencode_deep( $args ), is_string( $archive ) ? $archive : home_url( '/' ) ) );
		exit;
	}

	/**
	 * Build a product query from shortcode or block attributes.
	 *
	 * @param array<string, mixed> $args Display arguments.
	 * @return \WP_Query
	 */
	public static function query( $args ) {
		$settings = catazilo_get_settings();
		$sort     = isset( $args['orderby'] ) && isset( catazilo_sort_options()[ $args['orderby'] ] ) ? $args['orderby'] : $settings['default_sort'];
		$order    = catazilo_sort_query_args( $sort );
		$ids      = catazilo_sanitize_id_list( $args['ids'] ?? array() );

		$query_args = array(
			'post_type'           => catazilo_post_type(),
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => catazilo_products_per_page( absint( $args['limit'] ?? 0 ) ),
			'orderby'             => $order['orderby'],
			'order'               => $order['order'],
			'ignore_sticky_posts' => true,
		);

		if ( $ids ) {
			$query_args['post__in']       = $ids;
			$query_args['orderby']        = 'post__in';
			$query_args['posts_per_page'] = count( $ids );
		}

		$paged = absint( $args['paged'] ?? 0 );
		if ( $paged > 1 ) {
			$query_args['paged'] = $paged;
		}

		if ( ! empty( $args['category'] ) ) {
			$query_args['tax_query'][] = array(
				'taxonomy'         => catazilo_taxonomy( 'category' ),
				'field'            => 'slug',
				'terms'            => sanitize_title( (string) $args['category'] ),
				'include_children' => true,
			);
		}

		if ( ! empty( $args['tag'] ) ) {
			$query_args['tax_query'][] = array(
				'taxonomy' => catazilo_taxonomy( 'tag' ),
				'field'    => 'slug',
				'terms'    => sanitize_title( (string) $args['tag'] ),
			);
		}

		/**
		 * Filters product query arguments used by shortcodes and blocks.
		 *
		 * @param array<string, mixed> $query_args Query arguments.
		 * @param array<string, mixed> $args       Requested display arguments.
		 */
		$query_args = apply_filters( 'catazilo_catalog_query_args', $query_args, $args );

		return new \WP_Query( $query_args );
	}

	/**
	 * Related products strictly from the current product Flooring Type.
	 *
	 * @param int $product_id Product ID.
	 * @param int $count      Requested count.
	 * @return \WP_Post[]
	 */
	public static function related_products( $product_id, $count ) {
		$product_id = absint( $product_id );
		$count      = max( 0, min( 12, (int) $count ) );
		if ( 0 === $count || ! $product_id ) {
			return array();
		}

		// Imported catalogs can contain multiple records for the same product.
		// Excluding only the current post ID does not prevent identical cards.
		$current_title = self::related_product_title_key( get_the_title( $product_id ) );
		$seen_ids      = array( $product_id => true );
		$seen_titles   = array();
		if ( '' !== $current_title ) {
			$seen_titles[ $current_title ] = true;
		}
		$posts    = array();
		$term_ids = wp_get_object_terms( $product_id, catazilo_taxonomy( 'category' ), array( 'fields' => 'ids' ) );
		$base     = array(
			'post_type'           => catazilo_post_type(),
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => max( 30, $count * 10 ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'orderby'             => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		);

		// Only products belonging to the current product's exact Flooring Type.
		// Never fill empty slots with another type or with the current product.
		if ( is_wp_error( $term_ids ) || empty( $term_ids ) ) {
			return array();
		}
		$term_ids = array_map( 'absint', $term_ids );
		$args = $base;
		// The current product is skipped in the loop below ($seen_ids), not excluded in SQL.
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Related products must share the product's category; one IN clause, capped page size.
			array(
				'taxonomy'         => catazilo_taxonomy( 'category' ),
				'field'            => 'term_id',
				'terms'            => $term_ids,
				'operator'         => 'IN',
				'include_children' => false,
			),
		);
		$args = apply_filters( 'catazilo_related_products_args', $args, $product_id );
		// Re-apply the mandatory restriction after third-party query filters.
		$args['post_type']      = catazilo_post_type();
		$args['post_status']    = 'publish';
		$args['posts_per_page'] = max( 30, $count * 10 );
		$args['tax_query']     = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Same restriction, re-applied after third-party filters.
			array(
				'taxonomy'         => catazilo_taxonomy( 'category' ),
				'field'            => 'term_id',
				'terms'            => $term_ids,
				'operator'         => 'IN',
				'include_children' => false,
			),
		);
		for ( $page = 1; $page <= 5 && count( $posts ) < $count; ++$page ) {
			$args['paged'] = $page;
			$query = new \WP_Query( $args );
			$candidates = $query->posts;
			foreach ( $candidates as $candidate ) {
				if ( ! $candidate instanceof \WP_Post || isset( $seen_ids[ $candidate->ID ] ) ) {
					continue;
				}
				$seen_ids[ $candidate->ID ] = true;
				// Also verify candidates against actual taxonomy assignments.
				$assigned = wp_get_object_terms( $candidate->ID, catazilo_taxonomy( 'category' ), array( 'fields' => 'ids' ) );
				if ( is_wp_error( $assigned ) || ! array_intersect( $term_ids, array_map( 'absint', $assigned ) ) ) {
					continue;
				}
				$title_key = self::related_product_title_key( get_the_title( $candidate->ID ) );
				if ( '' === $title_key || isset( $seen_titles[ $title_key ] ) ) {
					continue;
				}
				$seen_titles[ $title_key ] = true;
				$posts[] = $candidate;
				if ( count( $posts ) >= $count ) {
					break;
				}
			}
			if ( count( $candidates ) < $args['posts_per_page'] ) {
				break;
			}
		}

		return array_slice( $posts, 0, $count );
	}

	/**
	 * Normalize a product name for duplicate detection without changing its display.
	 *
	 * @param string $title Product title.
	 * @return string
	 */
	private static function related_product_title_key( $title ) {
		return sanitize_title( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}}
