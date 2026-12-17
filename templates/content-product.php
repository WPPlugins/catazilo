<?php
/**
 * Product card.
 *
 * Markup uses plugin-only class names. Generic theme loop classes
 * are deliberately not used: theme
 * rules such as `.products .product{width:22%;float:left}` would otherwise
 * shrink or float the card inside the plugin grid.
 *
 * @package Catazilo
 *
 * @var array<string, mixed> $args Template arguments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id    = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : get_the_ID();
$settings      = catazilo_get_settings();
$show_image    = array_key_exists( 'show_image', $args ) ? (bool) $args['show_image'] : true;
$show_excerpt  = array_key_exists( 'show_excerpt', $args ) ? (bool) $args['show_excerpt'] : (bool) $settings['show_card_excerpt'];
$show_category = array_key_exists( 'show_category', $args ) ? (bool) $args['show_category'] : (bool) $settings['show_card_category'];
$columns       = isset( $args['columns'] ) ? absint( $args['columns'] ) : 0;
$card_style    = catazilo_resolve_card_style( (string) ( $args['card_style'] ?? '' ) );
$show_brand    = array_key_exists( 'show_brand', $args ) ? (bool) $args['show_brand'] : ! empty( $settings['show_card_brand'] );
$permalink     = get_permalink( $product_id );
$title         = get_the_title( $product_id );
$category_name = '';
$category_link = '';
if ( $show_category ) {
	$primary       = catazilo_primary_category( $product_id );
	$category_name = $primary ? $primary->name : '';
	if ( $primary ) {
		$category_url  = get_term_link( $primary );
		$category_link = is_wp_error( $category_url ) ? '' : (string) $category_url;
	}
}
$brand_name = '';
if ( $show_brand ) {
	$brands     = get_the_terms( $product_id, catazilo_taxonomy( 'brand' ) );
	$brand_name = is_array( $brands ) && $brands ? implode( ', ', wp_list_pluck( array_slice( $brands, 0, 2 ), 'name' ) ) : '';
}
$quote_url    = (string) $settings['quote_url'];
$cta_url      = $quote_url ? $quote_url : $permalink;
$cta_label    = $quote_url ? $settings['quote_label'] : __( 'Get a Quote', 'catazilo' );
$excerpt_raw  = trim( wp_strip_all_tags( catazilo_decode_rich_text( (string) get_post_field( 'post_excerpt', $product_id ) ) ) );
$excerpt_full = catazilo_format_rich_text( (string) get_post_field( 'post_excerpt', $product_id ) );
if ( '' === trim( wp_strip_all_tags( $excerpt_full ) ) ) {
	$excerpt_full = catazilo_format_rich_text( (string) get_post_field( 'post_content', $product_id ) );
}
$thumb_id = (int) get_post_thumbnail_id( $product_id );
$has_img  = $thumb_id && wp_attachment_is_image( $thumb_id );
$alt      = $has_img ? trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) ) : '';
$alt      = $alt ? $alt : $title;
$large    = $has_img ? wp_get_attachment_image_url( $thumb_id, 'large' ) : '';
$image    = $large ? $large : catazilo_placeholder_url();
$ratio    = in_array( $settings['image_ratio'], array( 'square', 'portrait', 'original' ), true ) ? $settings['image_ratio'] : 'square';
$quickview_rows = \Catazilo\Product_Presenter::specification_rows( $product_id );
$card_classes   = array( 'catazilo-card', 'catazilo-product-card', 'catazilo-card--' . $card_style, $has_img ? 'has-image' : 'no-image' );
if ( in_array( $card_style, array( 'editorial', 'showcase' ), true ) ) {
	// Photo-led designs crop to a fixed frame; the others keep the configured proportions.
	$ratio = 'portrait';
}
?>
<article class="<?php echo esc_attr( implode( ' ', $card_classes ) ); ?>" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>">
	<div class="catazilo-card-inner">
		<?php if ( $show_image ) : ?>
			<a class="catazilo-card-image-link" href="<?php echo esc_url( $permalink ); ?>" tabindex="-1" aria-hidden="true">
				<span class="catazilo-card-media is-<?php echo esc_attr( $ratio ); ?>">
					<?php
					if ( $has_img ) {
						echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							$thumb_id,
							catazilo_image_size( 'card' ),
							false,
							array(
								'class'    => 'catazilo-card-image',
								'alt'      => $alt,
								'loading'  => 'lazy',
								'decoding' => 'async',
								'sizes'    => catazilo_image_sizes_attr( $columns ),
							)
						);
					} else {
						echo '<img class="catazilo-card-image is-placeholder" src="' . esc_url( catazilo_placeholder_url() ) . '" alt="" width="800" height="800" loading="lazy" decoding="async" />';
					}
					?>
				</span>
			</a>
		<?php endif; ?>

		<div class="catazilo-card-body">
			<?php if ( $category_name || $brand_name ) : ?>
				<p class="catazilo-card-meta">
					<?php if ( $category_name ) : ?>
						<?php if ( '' !== $category_link ) : ?>
							<a class="catazilo-card-category" href="<?php echo esc_url( $category_link ); ?>"><?php echo esc_html( $category_name ); ?></a>
						<?php else : ?>
							<span class="catazilo-card-category"><?php echo esc_html( $category_name ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( $brand_name ) : ?>
						<span class="catazilo-card-brand"><?php echo esc_html( $brand_name ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<h3 class="catazilo-card-title">
				<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a>
			</h3>

			<?php if ( $show_excerpt && $excerpt_raw ) : ?>
				<p class="catazilo-card-excerpt"><?php echo esc_html( $excerpt_raw ); ?></p>
			<?php endif; ?>
		</div>

		<a class="catazilo-card-footer" href="<?php echo esc_url( $cta_url ); ?>" aria-label="<?php echo esc_attr( $cta_label . ': ' . $title ); ?>">
			<span class="catazilo-card-footer-label"><?php echo esc_html( $cta_label ); ?></span>
			<span class="catazilo-card-cta-icon" aria-hidden="true">
				<?php if ( 'minimal' === $card_style ) : ?>
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M7 17 17 7M9 7h8v8"/></svg>
				<?php else : ?>
					<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
				<?php endif; ?>
			</span>
		</a>
	</div>

	<button type="button" class="catazilo-card-quickview catazilo-btn-quickview" aria-haspopup="dialog" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product title. */ __( 'Quick view %s', 'catazilo' ), $title ) ); ?>"><?php esc_html_e( 'Quick view', 'catazilo' ); ?></button>

	<template class="catazilo-quickview-template">
		<div class="catazilo-quickview">
			<div class="catazilo-quickview-media">
				<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $alt ); ?>" />
			</div>
			<div class="catazilo-quickview-copy">
				<h2 id="catazilo-quickview-title" class="catazilo-quickview-title"><?php echo esc_html( $title ); ?></h2>
				<?php if ( $excerpt_full && trim( wp_strip_all_tags( $excerpt_full ) ) ) : ?>
					<?php // catazilo-content: description tables get the same table styling as on the product page. ?>
					<div class="catazilo-quickview-desc catazilo-content" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Product summary', 'catazilo' ); ?>"><?php echo catazilo_wrap_description_tables( $excerpt_full ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_format_rich_text() output. ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $quickview_rows ) ) : ?>
					<div class="catazilo-quickview-specs">
						<h3 class="catazilo-quickview-specs-title"><?php esc_html_e( 'Product Specifications', 'catazilo' ); ?></h3>
						<?php // Same table as the product page; the box scrolls when the list is long. ?>
						<div class="catazilo-quickview-specs-scroll" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Product Specifications', 'catazilo' ); ?>">
							<table class="catazilo-specs catazilo-quickview-specs-table">
								<tbody>
									<?php foreach ( $quickview_rows as $row ) : ?>
										<tr>
											<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
											<td><?php echo esc_html( $row['value'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				<?php endif; ?>
				<div class="catazilo-quickview-actions">
					<a class="catazilo-btn catazilo-btn-outline" href="<?php echo esc_url( $permalink ); ?>"><?php esc_html_e( 'View details', 'catazilo' ); ?></a>
					<?php catazilo_get_template( 'partials/product-actions.php' ); ?>
				</div>
			</div>
		</div>
	</template>
	<?php catazilo_enqueue_quickview(); ?>
</article>
