<?php
/**
 * Related products.
 *
 * @package Catazilo
 *
 * @var array<string, mixed> $args Template arguments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : get_the_ID();
$settings   = catazilo_get_settings();
$related    = Catazilo\Catalog_Query::related_products( $product_id, (int) $settings['related_count'] );

// Defense in depth: never render the current product or multiple cards with
// the same visible title, even if another plugin filters the related query.
$unique_related = array();
$seen_titles    = array();
$current_title  = sanitize_title( html_entity_decode( (string) get_the_title( $product_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
if ( '' !== $current_title ) {
	$seen_titles[ $current_title ] = true;
}
$seen_ids = array( $product_id => true );
$current_types = wp_get_object_terms( $product_id, catazilo_taxonomy( 'category' ), array( 'fields' => 'ids' ) );
$current_types = is_wp_error( $current_types ) ? array() : array_map( 'absint', $current_types );
foreach ( $related as $related_post ) {
	if ( ! $related_post instanceof WP_Post || isset( $seen_ids[ $related_post->ID ] ) ) {
		continue;
	}
	$seen_ids[ $related_post->ID ] = true;
	$related_types = wp_get_object_terms( $related_post->ID, catazilo_taxonomy( 'category' ), array( 'fields' => 'ids' ) );
	if ( ! $current_types || is_wp_error( $related_types ) || ! array_intersect( $current_types, array_map( 'absint', $related_types ) ) ) {
		continue;
	}
	$key = sanitize_title( html_entity_decode( (string) get_the_title( $related_post->ID ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	if ( '' === $key || isset( $seen_titles[ $key ] ) ) {
		continue;
	}
	$seen_titles[ $key ] = true;
	$unique_related[]   = $related_post;
}
$related = $unique_related;
if ( ! $related ) {
	return;
}

// Keep a 3-column track minimum so one related card sits at ~33% on the left
// instead of stretching to full width.
$related_columns = max( 3, min( 4, count( $related ) ) );
?>
<section class="catazilo-related" aria-labelledby="catazilo-related-title-<?php echo esc_attr( (string) $product_id ); ?>">
	<h2 class="catazilo-related-title" id="catazilo-related-title-<?php echo esc_attr( (string) $product_id ); ?>"><?php esc_html_e( 'Related products', 'catazilo' ); ?></h2>
	<div class="catazilo-grid catazilo-related-grid catazilo-grid--<?php echo esc_attr( catazilo_resolve_card_style() ); ?>" style="<?php echo esc_attr( catazilo_grid_style( $related_columns ) ); ?>">
		<?php
		// Some themed product-card templates rely on the global $post, instead of
		// the explicit product_id argument. Switch the post context per card.
		global $post;
		$catazilo_previous_post = $post;
		foreach ( $related as $related_post ) :
			$post = $related_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $post );
			catazilo_get_template(
				'content-product.php',
				array(
					'product_id' => $related_post->ID,
					'columns'    => $related_columns,
				)
			);
		endforeach;
		$post = $catazilo_previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $post instanceof WP_Post ) {
			setup_postdata( $post );
		} else {
			wp_reset_postdata();
		}
		?>
	</div>
</section>
