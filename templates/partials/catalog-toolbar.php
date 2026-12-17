<?php
/**
 * Catalog search and filters. Works without JavaScript.
 *
 * Markup is produced by Catazilo\Filter_Sidebar::sidebar_form() so the catalog and the
 * [catazilo] shortcode share one renderer: a sticky search field, filter
 * groups with View More / View Less, and the Clear filters footer.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filters          = catazilo_current_filters();
$settings         = catazilo_get_settings();
$current          = get_queried_object();
$action           = get_post_type_archive_link( catazilo_post_type() );
$orderby          = $filters['orderby'] ? $filters['orderby'] : $settings['default_sort'];
$collection_slugs = $filters['cz_category'];
if ( $current instanceof WP_Term && catazilo_taxonomy( 'category' ) === $current->taxonomy ) {
	$term_link = get_term_link( $current );
	if ( ! is_wp_error( $term_link ) ) {
		$action = $term_link;
	}
	if ( ! isset( $_GET['cz_category_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$collection_slugs = array( $current->slug );
	}
}

$hidden = array( 'cz_category_form' => '1' );
if ( $orderby && $orderby !== $settings['default_sort'] ) {
	$hidden['orderby'] = $orderby;
}

$catazilo_sidebar_args = array(
	'action'           => $action ? $action : '',
	'filters'          => $filters,
	'counts'           => catazilo_filter_term_counts(),
	'available'        => catazilo_available_filter_term_ids(),
	'collection_slugs' => $collection_slugs,
	'hidden'           => $hidden,
	'instance'         => 'catazilo',
	'reset_url'        => get_post_type_archive_link( catazilo_post_type() ),
);
echo Catazilo\Filter_Sidebar::sidebar_form( $catazilo_sidebar_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filter_Sidebar::sidebar_form() escapes every value it prints.

catazilo_enqueue_frontend( false, true );
