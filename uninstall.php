<?php
/**
 * Uninstall Catazilo.
 *
 * Nothing is removed unless "Delete data on uninstall" is enabled in the
 * settings. When it is, products, categories, brands, tags, attribute terms,
 * settings and temporary files are removed. Media Library files are never
 * deleted.
 *
 * WordPress does not load the plugin during uninstall, so identifiers are
 * listed here explicitly.
 *
 * @package Catazilo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data for the current site when cleanup is enabled.
 *
 * @return void
 */
function catazilo_uninstall_current_site() {
	global $wpdb;

	$settings = get_option( 'catazilo_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	$post_types = array( 'catazilo_product' );
	$taxonomies = array( 'catazilo_category', 'catazilo_brand', 'catazilo_tag' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-off cleanup.
	$attribute_taxonomies = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT taxonomy FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE %s",
			$wpdb->esc_like( 'catazilo_attr_' ) . '%'
		)
	);
	$taxonomies = array_merge( $taxonomies, array_map( 'strval', (array) $attribute_taxonomies ) );

	foreach ( $post_types as $post_type ) {
		register_post_type( $post_type, array( 'public' => false ) );
	}
	foreach ( $taxonomies as $taxonomy ) {
		register_taxonomy( $taxonomy, $post_types, array( 'public' => false ) );
	}

	foreach ( $post_types as $post_type ) {
		$post_ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'any',
				'numberposts'      => -1,
				'fields'           => 'ids',
			)
		);
		foreach ( $post_ids as $post_id ) {
			// Deletes the post, its meta and term relationships; attachments are kept.
			wp_delete_post( (int) $post_id, true );
		}
	}

	foreach ( $taxonomies as $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( is_wp_error( $terms ) ) {
			continue;
		}
		foreach ( $terms as $term_id ) {
			wp_delete_term( (int) $term_id, $taxonomy );
		}
	}

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'catazilo_' ) . '%',
			$wpdb->esc_like( '_transient_catazilo_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_catazilo_' ) . '%'
		)
	);
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( 'catazilo_' ) . '%'
		)
	);
	// phpcs:enable
	wp_cache_flush();

	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['basedir'] ) ) {
		catazilo_uninstall_remove_dir( trailingslashit( $uploads['basedir'] ) . 'catazilo/imports' );
	}
}

/**
 * Delete a plugin-owned temporary directory (CSV import files) and its parent if empty.
 *
 * @param string $dir Absolute path.
 * @return void
 */
function catazilo_uninstall_remove_dir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$files = glob( trailingslashit( $dir ) . '*' );
	foreach ( (array) $files as $file ) {
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
	foreach ( array( '.htaccess', 'index.php', 'index.html' ) as $guard ) {
		if ( is_file( trailingslashit( $dir ) . $guard ) ) {
			wp_delete_file( trailingslashit( $dir ) . $guard );
		}
	}
	// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	@rmdir( $dir );
	@rmdir( dirname( $dir ) );
	// phpcs:enable
}

if ( is_multisite() ) {
	$catazilo_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $catazilo_site_ids as $catazilo_site_id ) {
		switch_to_blog( (int) $catazilo_site_id );
		catazilo_uninstall_current_site();
		restore_current_blog();
	}
} else {
	catazilo_uninstall_current_site();
}
