<?php
/**
 * Rank Math sitemap providers for product-sitemap.xml and product-cat.xml.
 *
 * Loaded only from Sitemap_Manager::providers(), after Rank Math's provider classes
 * exist. Listing rules stay Rank Math's: these classes reuse its queries,
 * indexability checks and URL builders and only change the sitemap name and
 * the number of URLs per file.
 *
 * @package Catazilo
 */

namespace Catazilo;

use RankMath\Sitemap\Providers\Post_Type;
use RankMath\Sitemap\Providers\Taxonomy;
use RankMath\Sitemap\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products: /product-sitemap.xml (then /product-sitemap-2.xml … for large catalogs).
 */
class Rank_Math_Product_Sitemap extends Post_Type {
	/**
	 * Products fetched per database query.
	 */
	const BATCH = 500;

	/**
	 * Answer with a valid, empty sitemap instead of a 404 when nothing is indexable.
	 *
	 * @var bool
	 */
	public $should_show_empty = true;

	/**
	 * Only the Catazilo products sitemap.
	 *
	 * @param string $type Sitemap type.
	 * @return bool
	 */
	public function handles_type( $type ) {
		return Sitemap_Manager::PRODUCTS === $type;
	}

	/**
	 * Index entries: one per file.
	 *
	 * @param int $max_entries Rank Math links per sitemap (not used; see Sitemap_Manager::max_urls()).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_index_links( $max_entries ) {
		unset( $max_entries );
		$post_type = catazilo_post_type();
		if ( ! post_type_exists( $post_type ) || ! Sitemap_Manager::is_included( 'post' ) ) {
			return array();
		}
		$pages   = max( 1, (int) ceil( $this->get_post_type_count( $post_type ) / Sitemap_Manager::max_urls() ) );
		$lastmod = Sitemap::get_last_modified_gmt( $post_type );
		$links   = array();
		for ( $page = 1; $page <= $pages; $page++ ) {
			$links[] = array(
				'loc'     => Sitemap_Manager::url( Sitemap_Manager::PRODUCTS, $page ),
				'lastmod' => $lastmod,
			);
		}
		return $links;
	}

	/**
	 * URLs of one file. Same selection as Rank Math's own post type sitemap:
	 * published, not password protected, not noindex, not excluded, no
	 * canonical pointing elsewhere; the product archive comes first.
	 *
	 * @param string $type         Sitemap type.
	 * @param int    $max_entries  Rank Math links per sitemap (not used).
	 * @param int    $current_page Page number.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_sitemap_links( $type, $max_entries, $current_page ) {
		unset( $type, $max_entries );
		$post_type = catazilo_post_type();
		if ( ! post_type_exists( $post_type ) || ! Sitemap_Manager::is_included( 'post' ) ) {
			return array();
		}
		$limit  = Sitemap_Manager::max_urls();
		$page   = max( 1, (int) $current_page );
		$offset = ( $page - 1 ) * $limit;
		$end    = min( $offset + $limit, $this->get_post_type_count( $post_type ) );

		$links = array();
		$seen  = array();
		$add   = static function ( $url ) use ( &$links, &$seen ) {
			if ( empty( $url['loc'] ) || isset( $seen[ $url['loc'] ] ) ) {
				return;
			}
			$seen[ $url['loc'] ] = true;
			$links[]             = $url;
		};

		if ( 1 === $page ) {
			foreach ( $this->get_first_links( $post_type ) as $url ) {
				$add( $url );
			}
		}

		while ( $offset < $end ) {
			$count   = min( self::BATCH, $end - $offset );
			$posts   = $this->get_posts( $post_type, $count, $offset );
			$offset += $count;
			if ( empty( $posts ) ) {
				break;
			}
			foreach ( $posts as $post ) {
				if ( ! Sitemap::is_object_indexable( (int) $post->ID ) ) {
					continue;
				}
				$url = $this->get_url( $post );
				if ( ! is_array( $url ) ) {
					continue;
				}
				/** This filter is documented in Rank Math's post type sitemap provider. */
				$url = apply_filters( 'rank_math/sitemap/entry', $url, 'post', $post );
				if ( is_array( $url ) ) {
					$add( $url );
				}
			}
		}

		return $links;
	}
}

/**
 * Product categories: /product-cat.xml.
 */
class Rank_Math_Category_Sitemap extends Taxonomy {
	/**
	 * Answer with a valid, empty sitemap instead of a 404 when nothing is indexable.
	 *
	 * @var bool
	 */
	public $should_show_empty = true;

	/**
	 * Only the Catazilo categories sitemap.
	 *
	 * @param string $type Sitemap type.
	 * @return bool
	 */
	public function handles_type( $type ) {
		return Sitemap_Manager::CATEGORIES === $type;
	}

	/**
	 * Index entries: one per file.
	 *
	 * @param int $max_entries Rank Math links per sitemap (not used; see Sitemap_Manager::max_urls()).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_index_links( $max_entries ) {
		unset( $max_entries );
		$taxonomy = get_taxonomy( catazilo_taxonomy( 'category' ) );
		if ( ! $taxonomy || ! Sitemap_Manager::is_included( 'term' ) ) {
			return array();
		}
		$pages   = max( 1, (int) ceil( count( (array) $this->get_terms( $taxonomy, 0, 1 ) ) / Sitemap_Manager::max_urls() ) );
		$lastmod = Sitemap::get_last_modified_gmt( (array) $taxonomy->object_type );
		$links   = array();
		for ( $page = 1; $page <= $pages; $page++ ) {
			$links[] = array(
				'loc'     => Sitemap_Manager::url( Sitemap_Manager::CATEGORIES, $page ),
				'lastmod' => $lastmod,
			);
		}
		return $links;
	}

	/**
	 * URLs of one file, selected by Rank Math's taxonomy provider (noindex,
	 * excluded terms, empty-term setting, canonical exclusion). Only the
	 * product category taxonomy: never brands, tags or attributes.
	 *
	 * @param string $type         Sitemap type.
	 * @param int    $max_entries  Rank Math links per sitemap (not used).
	 * @param int    $current_page Page number.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_sitemap_links( $type, $max_entries, $current_page ) {
		unset( $type, $max_entries );
		$taxonomy = catazilo_taxonomy( 'category' );
		if ( ! taxonomy_exists( $taxonomy ) || ! Sitemap_Manager::is_included( 'term' ) ) {
			return array();
		}
		// Rank Math would redirect based on its own links-per-sitemap setting.
		add_filter( 'rank_math/sitemap/maybe_redirect', '__return_false', 99 );
		$found = parent::get_sitemap_links( $taxonomy, Sitemap_Manager::max_urls(), max( 1, (int) $current_page ) );
		remove_filter( 'rank_math/sitemap/maybe_redirect', '__return_false', 99 );

		$links = array();
		$seen  = array();
		foreach ( (array) $found as $url ) {
			if ( empty( $url['loc'] ) || isset( $seen[ $url['loc'] ] ) ) {
				continue;
			}
			$seen[ $url['loc'] ] = true;
			$links[]             = $url;
		}
		return $links;
	}
}
