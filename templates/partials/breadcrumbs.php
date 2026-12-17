<?php
/**
 * Breadcrumbs.
 *
 * @package Catazilo
 *
 * @var array<string, mixed> $args Template arguments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings = catazilo_get_settings();
$crumbs   = array(
	array(
		'label' => __( 'Home', 'catazilo' ),
		'url'   => home_url( '/' ),
	),
	array(
		'label' => $settings['archive_title'],
		'url'   => get_post_type_archive_link( catazilo_post_type() ),
	),
);

if ( is_tax( catazilo_taxonomy( 'category' ) ) || is_tax( catazilo_taxonomy( 'tag' ) ) ) {
	$term = get_queried_object();
	if ( $term instanceof WP_Term && catazilo_taxonomy( 'category' ) === $term->taxonomy ) {
		$ancestors = array_reverse( get_ancestors( $term->term_id, catazilo_taxonomy( 'category' ), 'taxonomy' ) );
		foreach ( $ancestors as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, catazilo_taxonomy( 'category' ) );
			if ( $ancestor instanceof WP_Term ) {
				$link = get_term_link( $ancestor );
				$crumbs[] = array(
					'label' => $ancestor->name,
					'url'   => is_wp_error( $link ) ? '' : $link,
				);
			}
		}
	}
	if ( $term instanceof WP_Term ) {
		$crumbs[] = array(
			'label' => $term->name,
			'url'   => '',
		);
	}
} elseif ( is_singular( catazilo_post_type() ) ) {
	$product_id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : get_the_ID();
	$category   = catazilo_primary_category( $product_id );
	if ( $category instanceof WP_Term ) {
		$ancestors = array_reverse( get_ancestors( $category->term_id, catazilo_taxonomy( 'category' ), 'taxonomy' ) );
		$ancestors[] = $category->term_id;
		foreach ( $ancestors as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, catazilo_taxonomy( 'category' ) );
			if ( ! $ancestor instanceof WP_Term ) {
				continue;
			}
			$link = get_term_link( $ancestor );
			$crumbs[] = array(
				'label' => $ancestor->name,
				'url'   => is_wp_error( $link ) ? '' : $link,
			);
		}
	}
	$crumbs[] = array(
		'label' => get_the_title( $product_id ),
		'url'   => '',
	);
}
?>
<nav class="catazilo-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'catazilo' ); ?>">
	<ol>
		<?php foreach ( $crumbs as $index => $crumb ) : ?>
			<li>
				<?php if ( ! empty( $crumb['url'] ) && $index < count( $crumbs ) - 1 ) : ?>
					<a href="<?php echo esc_url( $crumb['url'] ); ?>"><?php echo esc_html( $crumb['label'] ); ?></a>
				<?php else : ?>
					<span <?php echo $index === count( $crumbs ) - 1 ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $crumb['label'] ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</nav>
