<?php
/**
 * Plugin dashboard.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview screen with catalog counts and recent products.
 */
class Admin_Overview {
	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_trash' ) );
	}

	/**
	 * Move a catalog product to the trash and return to the dashboard.
	 *
	 * @return void
	 */
	public static function maybe_trash() {
		if ( ! isset( $_GET['action'], $_GET['product_id'] ) || 'catazilo_trash_product' !== $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$product_id = absint( wp_unslash( $_GET['product_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'catazilo_trash_product_' . $product_id );

		if ( $product_id && catazilo_post_type() === get_post_type( $product_id ) && current_user_can( 'delete_post', $product_id ) ) {
			wp_trash_post( $product_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=catazilo-settings&tab=dashboard' ) );
		exit;
	}

	/**
	 * Render the dashboard inside the settings screen.
	 *
	 * @return void
	 */
	public static function render_panel() {
		self::render_contents( true );
	}

	/**
	 * Render the dashboard on its own.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this screen.', 'catazilo' ) );
		}
		self::render_contents( false );
	}

	/**
	 * Number of terms in a taxonomy, 0 when it is unavailable.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private static function term_count( $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return 0;
		}
		$count = wp_count_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		return is_wp_error( $count ) ? 0 : (int) $count;
	}

	/**
	 * Products (any non-trashed status) without a usable featured image:
	 * no _thumbnail_id, or an ID that no longer points to an attachment.
	 *
	 * @return int
	 */
	private static function missing_image_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single aggregate count for the dashboard.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = '_thumbnail_id' )
				LEFT JOIN {$wpdb->posts} a ON ( a.ID = CAST( m.meta_value AS UNSIGNED ) AND a.post_type = 'attachment' )
				WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' ) AND a.ID IS NULL",
				catazilo_post_type()
			)
		);
	}

	/**
	 * Catalog counts and recent products.
	 *
	 * @param bool $embedded Whether this is the settings tab.
	 * @return void
	 */
	private static function render_contents( $embedded ) {
		$counts    = wp_count_posts( catazilo_post_type() );
		$published = isset( $counts->publish ) ? (int) $counts->publish : 0;
		$drafts    = isset( $counts->draft ) ? (int) $counts->draft : 0;
		$pending   = isset( $counts->pending ) ? (int) $counts->pending : 0;
		$private   = isset( $counts->private ) ? (int) $counts->private : 0;
		$scheduled = isset( $counts->future ) ? (int) $counts->future : 0;
		$total     = $published + $drafts + $pending + $private + $scheduled;

		$collections   = self::term_count( catazilo_taxonomy( 'category' ) );
		$vendors       = self::term_count( catazilo_taxonomy( 'brand' ) );
		$tags          = self::term_count( catazilo_taxonomy( 'tag' ) );
		$attributes    = count( (array) Attribute_Registry::all() );
		$missing_image = self::missing_image_count();

		$recent = new \WP_Query(
			array(
				'post_type'              => catazilo_post_type(),
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => 6,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		include CATAZILO_PATH . 'admin/views/overview.php';
	}
}
