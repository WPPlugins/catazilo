<?php
/**
 * Optional illustrative catalog products, never installed automatically.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates example products on request from Import / Export.
 */
final class Sample_Products {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_catazilo_create_demo_products', array( __CLASS__, 'import' ) );
	}

	/**
	 * Post meta key marking demo products (value: demo SKU).
	 *
	 * @return string
	 */
	public static function marker() {
		return catazilo_meta_key( 'demo_example' );
	}

	/**
	 * Notice shown after an import attempt.
	 *
	 * @param string $code done|error|busy.
	 * @return string
	 */
	public static function notice_text( $code ) {
		switch ( $code ) {
			case 'done':
				return __( 'Demo import complete. Check Products → All Products and the product archive. Existing examples were skipped.', 'catazilo' );
			case 'error':
				return __( 'Demo import could not complete. Check file permissions and the PHP error log.', 'catazilo' );
			case 'busy':
				return __( 'A demo import is already running. Wait a moment and reload this page.', 'catazilo' );
		}
		return __( 'No changes made.', 'catazilo' );
	}

	/**
	 * Demo product definitions: name, image key, SKU, category, color, description.
	 *
	 * @return array<int, array<int, string>>
	 */
	private static function definitions() {
		return array(
			array( 'Shaker White', 'white', 'SW-DEMO', 'Shaker', 'White', 'Classic white recessed-panel sample cabinet door.' ),
			array( 'Shaker Dove', 'dove', 'SD-DEMO', 'Shaker', 'Dove', 'Soft gray recessed-panel sample cabinet door.' ),
			array( 'Shaker Grain', 'grain', 'SG-DEMO', 'Shaker', 'Grain', 'Warm wood-look recessed-panel sample cabinet door.' ),
			array( 'Shaker Evergreen', 'evergreen', 'SE-DEMO', 'Shaker', 'Evergreen', 'Deep green recessed-panel sample cabinet door.' ),
			array( 'Slab Natural Oak', 'oak', 'SO-DEMO', 'Slab', 'Natural Oak', 'Natural wood-look flat-panel sample cabinet door.' ),
			array( 'Slab Charcoal', 'charcoal', 'SC-DEMO', 'Slab', 'Charcoal', 'Dark flat-panel sample cabinet door.' ),
		);
	}

	/**
	 * Redirect back to Import / Export with a notice code.
	 *
	 * @param string $code Notice code.
	 * @return void
	 */
	private static function redirect( $code ) {
		wp_safe_redirect( add_query_arg( 'cz_demo', $code, admin_url( 'edit.php?post_type=' . catazilo_post_type() . '&page=catazilo-import-export' ) ) );
		exit;
	}

	/**
	 * Create the demo products (admin-post handler).
	 *
	 * @return void
	 */
	public static function import() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Not authorized.', 'catazilo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'catazilo_create_demo_products' );
		$status = ! empty( $_POST['publish_demo'] ) ? 'publish' : 'draft';
		$failed = false;

		// Guard against a double-click creating each demo product twice.
		if ( ! catazilo_acquire_lock( 'demo_import', MINUTE_IN_SECONDS ) ) {
			self::redirect( 'busy' );
		}

		$post_type = catazilo_post_type();
		foreach ( self::definitions() as $product ) {
			list( $name, $image_key, $sku, $category, $color, $description ) = $product;
			$slug = 'catazilo-demo-' . $image_key;

			// Never add demo duplicates of an actual product with matching title/SKU.
			if ( Duplicate_Detector::unique_sku_id( $sku ) || Duplicate_Detector::sku_ambiguous( $sku ) ) {
				continue;
			}
			$same_name = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'title'          => $name,
					'posts_per_page' => 2,
					'fields'         => 'ids',
				)
			);
			if ( ! $same_name ) {
				$same_name = get_posts(
					array(
						'post_type'      => $post_type,
						'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
						'title'          => $name . ' (Demo)',
						'posts_per_page' => 1,
						'fields'         => 'ids',
					)
				);
			}
			// A demo product is optional and must never displace a real listing.
			if ( $same_name ) {
				continue;
			}
			// Do not overwrite any existing product, including one using a reserved demo slug.
			if ( get_page_by_path( $slug, OBJECT, $post_type ) ) {
				continue;
			}
			$existing = get_posts(
				array(
					'post_type'   => $post_type,
					'post_status' => 'any',
					'numberposts' => 1,
					'fields'      => 'ids',
					'meta_key'    => self::marker(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'  => $sku, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( $existing ) {
				continue;
			}

			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => $post_type,
						'post_title'   => $name . ' (Demo)',
						'post_name'    => $slug,
						'post_status'  => $status,
						'post_content' => '<p>' . esc_html( $description ) . '</p><p>' . esc_html__( 'Illustrative demo product for layout and filtering tests. Not an official manufacturer listing.', 'catazilo' ) . '</p>',
						'post_excerpt' => $description,
					)
				),
				true
			);
			if ( is_wp_error( $id ) || ! $id ) {
				$failed = true;
				continue;
			}
			update_post_meta( $id, self::marker(), $sku );
			update_post_meta( $id, catazilo_meta_key( 'sku' ), $sku );
			self::term( $id, catazilo_taxonomy( 'category' ), $category );
			self::term( $id, catazilo_taxonomy( 'brand' ), 'Demo Cabinetry' );
			self::term( $id, catazilo_taxonomy( 'tag' ), 'Demo Product' );

			if ( ! Attribute_Registry::get( 'color' ) ) {
				Attribute_Registry::save(
					array(
						'name'       => __( 'Color', 'catazilo' ),
						'slug'       => 'color',
						'visible'    => 1,
						'filterable' => 1,
					)
				);
			}
			$taxonomy = Attribute_Registry::taxonomy( 'color' );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				Attribute_Registry::register_taxonomies();
			}
			self::term( $id, $taxonomy, $color );

			$attachment_id = self::attach_image( CATAZILO_PATH . 'assets/demo/' . $image_key . '.jpg', $id, $name );
			if ( $attachment_id ) {
				set_post_thumbnail( $id, $attachment_id );
			} else {
				$failed = true;
			}
		}

		catazilo_release_lock( 'demo_import' );
		self::redirect( $failed ? 'error' : 'done' );
	}

	/**
	 * Assign one term by name, creating it when missing.
	 *
	 * @param int    $post_id  Product ID.
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Term name.
	 * @return void
	 */
	private static function term( $post_id, $taxonomy, $name ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return;
		}
		$term = term_exists( $name, $taxonomy );
		if ( ! $term ) {
			$term = wp_insert_term( $name, $taxonomy );
		}
		if ( is_wp_error( $term ) || ! $term ) {
			return;
		}
		$term_id = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
		wp_set_object_terms( $post_id, array( $term_id ), $taxonomy, false );
	}

	/**
	 * Copy a bundled demo image into the Media Library.
	 *
	 * @param string $source  Bundled image path.
	 * @param int    $post_id Product ID.
	 * @param string $name    Product name.
	 * @return int Attachment ID, or 0.
	 */
	private static function attach_image( $source, $post_id, $name ) {
		if ( ! is_readable( $source ) ) {
			return 0;
		}
		$upload = wp_upload_bits( 'catazilo-demo-' . sanitize_title( $name ) . '.jpg', null, (string) file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $name . ' (Illustrative Demo Image)',
				'post_status'    => 'inherit',
				'post_parent'    => $post_id,
			),
			$upload['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		if ( $metadata ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $name . ' illustrative cabinet sample' );
		return (int) $attachment_id;
	}
}
