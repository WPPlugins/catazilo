<?php
/**
 * Product matching for imports/synchronization, and the duplicate review tool.
 *
 * Nothing in this class deletes posts or media. The only write actions are
 * user-initiated, reversible ones: moving a selected product to Draft, or
 * marking a group as "not duplicates" so it stops being reported.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duplicate detection helpers.
 */
final class Duplicate_Detector {
	const DISMISSED_OPTION = 'catazilo_dismissed_duplicate_groups';
	const LIVE_STATUSES    = array( 'publish', 'private', 'pending', 'draft', 'future' );

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_catazilo_duplicate_action', array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * Catalog IDs using a SKU (case-insensitive, trimmed), excluding trash.
	 *
	 * @param string $sku   SKU.
	 * @param int    $limit Maximum IDs.
	 * @return int[]
	 */
	public static function ids_for_sku( $sku, $limit = 2 ) {
		global $wpdb;
		$sku = trim( (string) $sku );
		if ( '' === $sku ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Case- and space-insensitive SKU match (LOWER/TRIM) that WP_Query cannot express; prepared. Not cached: imports must see SKUs written moments earlier.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = %s
				AND p.post_status NOT IN ('trash','auto-draft','inherit')
				AND LOWER(TRIM(m.meta_value)) = LOWER(%s)
				GROUP BY p.ID
				ORDER BY p.ID ASC
				LIMIT %d",
				catazilo_meta_key( 'sku' ),
				catazilo_post_type(),
				$sku,
				max( 1, (int) $limit )
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Only return an ID when a SKU identifies exactly one catalog record.
	 *
	 * @param string $sku SKU.
	 * @return int
	 */
	public static function unique_sku_id( $sku ) {
		$ids = self::ids_for_sku( $sku, 2 );
		return 1 === count( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * Whether a SKU is already shared by more than one catalog record.
	 *
	 * @param string $sku SKU.
	 * @return bool
	 */
	public static function sku_ambiguous( $sku ) {
		return count( self::ids_for_sku( $sku, 2 ) ) > 1;
	}

	/**
	 * Normalized product name for comparison (display text is never changed).
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public static function title_key( $title ) {
		return sanitize_title( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Specification signature from a CSV attribute string (Name:Value|Value;...).
	 *
	 * @param string $raw Attribute string.
	 * @return string
	 */
	public static function spec_key_from_string( $raw ) {
		$specs = array();
		foreach ( array_filter( array_map( 'trim', explode( ';', (string) $raw ) ) ) as $group ) {
			$pieces = explode( ':', $group, 2 );
			if ( count( $pieces ) < 2 ) {
				continue;
			}
			$name   = substr( sanitize_title( $pieces[0] ), 0, 20 );
			$values = array_filter( array_map( static function ( $value ) {
				return sanitize_title( trim( $value ) );
			}, explode( '|', $pieces[1] ) ) );
			if ( '' !== $name && $values ) {
				sort( $values );
				$specs[ $name ] = implode( ',', $values );
			}
		}
		ksort( $specs );
		return self::encode_specs( $specs );
	}

	/**
	 * Specification signature of a saved product (its attribute terms).
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function spec_key_for_product( $product_id ) {
		$specs = array();
		foreach ( Attribute_Registry::all() as $attribute ) {
			$taxonomy = Attribute_Registry::taxonomy( $attribute['slug'] );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $product_id, $taxonomy );
			if ( ! $terms || is_wp_error( $terms ) ) {
				continue;
			}
			$values = array();
			foreach ( $terms as $term ) {
				$values[] = sanitize_title( $term->name );
			}
			sort( $values );
			$specs[ $attribute['slug'] ] = implode( ',', $values );
		}
		ksort( $specs );
		return self::encode_specs( $specs );
	}

	/**
	 * Stable string for a spec map.
	 *
	 * @param array<string, string> $specs Specs.
	 * @return string
	 */
	private static function encode_specs( $specs ) {
		$parts = array();
		foreach ( $specs as $name => $values ) {
			$parts[] = $name . '=' . $values;
		}
		return implode( ';', $parts );
	}

	/**
	 * Existing product with the same title and specifications, for rows that
	 * carry no ID, slug or SKU.
	 *
	 * @param string      $title      Product title.
	 * @param string|null $attributes CSV attribute string, or null when the file has no attribute column.
	 * @param int[]       $exclude    Products already written by this import run.
	 * @return int|\WP_Error Matching ID, 0 for none, WP_Error when ambiguous.
	 */
	public static function find_by_title_and_specs( $title, $attributes, $exclude = array() ) {
		$key = self::title_key( $title );
		if ( '' === $key ) {
			return 0;
		}
		$candidates = get_posts(
			array(
				'post_type'        => catazilo_post_type(),
				'post_status'      => self::LIVE_STATUSES,
				'title'            => $title,
				'posts_per_page'   => 50 + count( (array) $exclude ),
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);
		// Excluded IDs are skipped here instead of with post__not_in.
		$excluded = array_flip( array_map( 'absint', (array) $exclude ) );
		$matches = array();
		$wanted  = null === $attributes ? null : self::spec_key_from_string( $attributes );
		foreach ( $candidates as $id ) {
			if ( isset( $excluded[ (int) $id ] ) ) {
				continue;
			}
			if ( self::title_key( get_the_title( $id ) ) !== $key ) {
				continue;
			}
			// A product that has its own SKU is identified by it, not by name.
			if ( '' !== trim( (string) get_post_meta( $id, catazilo_meta_key( 'sku' ), true ) ) ) {
				continue;
			}
			if ( null !== $wanted && self::spec_key_for_product( $id ) !== $wanted ) {
				continue;
			}
			$matches[] = (int) $id;
		}
		if ( ! $matches ) {
			return 0;
		}
		if ( null === $wanted && count( $matches ) > 1 ) {
			return new \WP_Error( 'catazilo_ambiguous_title' );
		}
		// Identical title + specifications: rows map in ID order, so a file
		// with two identical rows keeps updating the same two products.
		return $matches[0];
	}

	/**
	 * Read-only report of probable duplicates.
	 *
	 * Groups by the same SKU or the same title with identical specifications and
	 * no SKU. Same-name items
	 * with different specifications are not reported.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function review_groups() {
		global $wpdb;
		$sku_key = catazilo_meta_key( 'sku' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only duplicate report: one prepared aggregate query (title + SKU per product) instead of thousands of meta lookups. Not cached: the report must show current data.
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_status,
					MAX(CASE WHEN m.meta_key = %s THEN m.meta_value END) AS sku
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = %s AND p.post_status IN ('publish','draft','pending','private','future')
				GROUP BY p.ID, p.post_title, p.post_status
				ORDER BY p.ID ASC
				LIMIT 5000",
				$sku_key,
				$sku_key,
				catazilo_post_type()
			),
			ARRAY_A
		);

		$grouped = array();
		foreach ( (array) $rows as $row ) {
			$id     = (int) $row['ID'];
			$sku    = trim( (string) $row['sku'] );
			$item   = array(
				'id'     => $id,
				'title'  => (string) $row['post_title'],
				'sku'    => $sku,
				'status' => (string) $row['post_status'],
			);
			if ( '' !== $sku ) {
				$grouped[ 'sku:' . strtolower( $sku ) ][] = $item;
			} else {
				$title = self::title_key( $row['post_title'] );
				if ( '' !== $title ) {
					$grouped[ 'title:' . $title ][] = $item;
				}
			}
		}

		$dismissed = self::dismissed();
		$groups    = array();
		foreach ( $grouped as $key => $items ) {
			if ( count( $items ) < 2 ) {
				continue;
			}
			if ( str_starts_with( $key, 'title:' ) ) {
				// Same name is only a probable duplicate when specifications match too.
				$by_spec = array();
				foreach ( $items as $item ) {
					$by_spec[ self::spec_key_for_product( $item['id'] ) ][] = $item;
				}
				foreach ( $by_spec as $spec => $spec_items ) {
					if ( count( $spec_items ) > 1 ) {
						$groups[ $key . '|' . md5( $spec ) ] = $spec_items;
					}
				}
				continue;
			}
			$groups[ $key ] = $items;
		}

		foreach ( array_keys( $groups ) as $key ) {
			if ( isset( $dismissed[ self::group_hash( $key, $groups[ $key ] ) ] ) ) {
				unset( $groups[ $key ] );
			}
		}
		return $groups;
	}

	/**
	 * Human label for a group key.
	 *
	 * @param string $key Group key.
	 * @return string
	 */
	public static function group_label( $key ) {
		if ( str_starts_with( $key, 'sku:' ) ) {
			/* translators: %s: SKU. */
			return sprintf( __( 'Same SKU: %s', 'catazilo' ), substr( $key, 4 ) );
		}
		return __( 'Same name and specifications, no SKU', 'catazilo' );
	}

	/**
	 * Stable hash for a dismissed group: changes when its members change, so a
	 * new duplicate of a dismissed group is reported again.
	 *
	 * @param string                           $key   Group key.
	 * @param array<int, array<string, mixed>> $items Members.
	 * @return string
	 */
	public static function group_hash( $key, $items ) {
		$ids = wp_list_pluck( $items, 'id' );
		sort( $ids );
		return md5( $key . '|' . implode( ',', $ids ) );
	}

	/**
	 * Dismissed group hashes.
	 *
	 * @return array<string, bool>
	 */
	private static function dismissed() {
		$saved = get_option( self::DISMISSED_OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Handle "Move to draft" and "Not duplicates" actions from the review panel.
	 *
	 * @return void
	 */
	public static function handle_action() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to review products.', 'catazilo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'catazilo_duplicate_action' );

		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$message = 'none';

		if ( 'draft' === $do ) {
			$id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			if ( $id && catazilo_post_type() === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
				// Reversible: the product, its images and links are kept.
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'draft',
					)
				);
				update_post_meta( $id, catazilo_meta_key( 'drafted_as_duplicate' ), time() );
				$message = 'drafted';
			}
		} elseif ( 'dismiss' === $do && current_user_can( 'manage_options' ) ) {
			$hash = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
			if ( '' !== $hash ) {
				$dismissed          = self::dismissed();
				$dismissed[ $hash ] = true;
				update_option( self::DISMISSED_OPTION, $dismissed, false );
				$message = 'dismissed';
			}
		} elseif ( 'reset' === $do && current_user_can( 'manage_options' ) ) {
			delete_option( self::DISMISSED_OPTION );
			$message = 'reset';
		}

		wp_safe_redirect( add_query_arg( 'cz_dup', $message, admin_url( 'edit.php?post_type=' . catazilo_post_type() . '&page=catazilo-import-export' ) ) . '#catazilo-duplicates' );
		exit;
	}
}
