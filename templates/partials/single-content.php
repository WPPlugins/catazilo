<?php
/**
 * Single product content.
 *
 * One set of content, four compositions (Settings > Single Product):
 *  - split:     gallery with a vertical thumbnail rail left, sticky details right,
 *               description and specifications in tabs.
 *  - stacked:   title band first, then gallery beside a key-facts and
 *               enquiry card, then numbered description and spec sections.
 *  - gallery:   full-width photo studio with a filmstrip, then title and
 *               enquiry columns, key facts and tabs.
 *  - editorial: magazine headline, asymmetric image/text columns, then
 *               labelled description and spec-sheet sections.
 *
 * Absent content prints nothing: no empty header, column, panel or section.
 *
 * The four layouts share one set of catazilo_before_* / catazilo_after_* hooks,
 * each called from one place in this file.
 *
 * @package Catazilo
 *
 * @var array<string, mixed> $args Template arguments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : get_the_ID();

// Password-protected product: title and the WordPress password form only.
if ( post_password_required( $product_id ) ) {
	$protected = '<article class="catazilo-single catazilo-protected"><h1 class="catazilo-title">' . esc_html( get_the_title( $product_id ) ) . '</h1>' . get_the_password_form( $product_id ) . '</article>';
	echo wp_kses( $protected, catazilo_kses_allowed_html( 'password' ) );
	return;
}

$settings   = catazilo_get_settings();
$layout     = isset( catazilo_single_layouts()[ $settings['single_layout'] ] ) ? $settings['single_layout'] : 'split';

/**
 * Fires before the product page content.
 *
 * @param int $product_id Product ID.
 */
do_action( 'catazilo_before_product_content', $product_id );

// Gallery: only when the product has real images — never an empty shell.
$has_images   = has_post_thumbnail( $product_id ) || (bool) catazilo_get_gallery_ids( $product_id );
$show_gallery = $has_images;

// Short description.
$excerpt_html = '';
if ( ! empty( $settings['show_short_description'] ) ) {
	$excerpt = (string) get_post_field( 'post_excerpt', $product_id );
	if ( '' !== trim( wp_strip_all_tags( catazilo_decode_rich_text( $excerpt ) ) ) ) {
		$excerpt_html = '<div class="catazilo-short-description" data-scroll-label="' . esc_attr__( 'Product summary', 'catazilo' ) . '">' . catazilo_format_rich_text( $excerpt ) . '</div>';
	}
}

// Brand, category and tag lines. Empty lists produce nothing (no empty wrappers).
$catazilo_meta = '';
// SKU: shown only when the product has one; an empty SKU prints nothing.
$catazilo_sku = trim( (string) get_post_meta( $product_id, catazilo_meta_key( 'sku' ), true ) );
if ( '' !== $catazilo_sku ) {
	$catazilo_meta .= '<span class="catazilo-meta catazilo-sku"><span class="catazilo-meta-label">' . esc_html__( 'SKU', 'catazilo' ) . '</span> <span class="catazilo-sku-value">' . esc_html( $catazilo_sku ) . '</span></span>';
}
if ( ! empty( $settings['show_vendor'] ) ) {
	$vendor_label = rtrim( trim( (string) catazilo_catalog_label( 'vendor_singular' ) ), " \t:" );
	$vendors      = get_the_term_list( $product_id, catazilo_taxonomy( 'brand' ), '<span class="catazilo-meta catazilo-vendor"><span class="catazilo-meta-label">' . esc_html( $vendor_label ) . '</span> ', ', ', '</span>' );
	if ( is_string( $vendors ) && '' !== trim( wp_strip_all_tags( $vendors ) ) ) {
		$catazilo_meta .= $vendors;
	}
}
if ( ! empty( $settings['show_collection'] ) || ! empty( $settings['show_categories'] ) ) {
	$collection_label = rtrim( trim( (string) catazilo_catalog_label( 'collection_singular' ) ), " \t:" );
	$collections      = get_the_term_list( $product_id, catazilo_taxonomy( 'category' ), '<span class="catazilo-meta catazilo-collection"><span class="catazilo-meta-label">' . esc_html( $collection_label ) . '</span> ', ', ', '</span>' );
	if ( is_string( $collections ) && '' !== trim( wp_strip_all_tags( $collections ) ) ) {
		$catazilo_meta .= $collections;
	}
}
if ( ! empty( $settings['show_tags'] ) ) {
	$tags_label = rtrim( trim( __( 'Tags', 'catazilo' ) ), " \t:" );
	$tags       = get_the_term_list( $product_id, catazilo_taxonomy( 'tag' ), '<span class="catazilo-meta catazilo-tags"><span class="catazilo-meta-label">' . esc_html( $tags_label ) . '</span> ', ', ', '</span>' );
	if ( is_string( $tags ) && '' !== trim( wp_strip_all_tags( $tags ) ) ) {
		$catazilo_meta .= $tags;
	}
}
$meta_html = '' !== trim( wp_strip_all_tags( $catazilo_meta ) )
	? '<div class="catazilo-product-meta">' . wp_kses_post( $catazilo_meta ) . '</div>'
	: '';

// Quote buttons and contact details render nothing when they are not configured.
$actions_html = trim( catazilo_get_template_html( 'partials/product-actions.php' ) );
$contact_html = trim( catazilo_get_template_html( 'partials/product-contact.php' ) );

// Eyebrow above the title: the product's primary category.
$kicker_html = '';
if ( ! empty( $settings['show_collection'] ) || ! empty( $settings['show_categories'] ) || 'editorial' === $layout ) {
	$primary = catazilo_primary_category( $product_id );
	if ( $primary ) {
		$primary_link = get_term_link( $primary );
		$kicker_html  = '<p class="catazilo-kicker">' . ( is_wp_error( $primary_link ) ? esc_html( $primary->name ) : '<a href="' . esc_url( $primary_link ) . '">' . esc_html( $primary->name ) . '</a>' ) . '</p>';
	}
}

$product_title = trim( (string) get_the_title( $product_id ) );
$title_html    = '' !== $product_title
	? '<h1 class="catazilo-title">' . esc_html( $product_title ) . '</h1>'
	: '';

// Description and specifications. Empty sections are left out entirely: an
// enabled setting alone is not evidence that this product has content.
$description       = (string) get_post_field( 'post_content', $product_id );
$description_plain = trim( wp_strip_all_tags( strip_shortcodes( catazilo_decode_rich_text( $description ) ) ) );
$has_description   = '' !== $description_plain || has_shortcode( $description, 'gallery' ) || (bool) preg_match( '/<(?:img|video|iframe|audio|picture|object|embed|table)\b|<!--\s*wp:(?:image|gallery|video|audio|embed|cover|media-text|table|html|shortcode|file)\b|\[[a-z][a-z0-9_-]*(?:\s|\])/', $description );
$spec_rows         = ! empty( $settings['show_attributes'] ) ? Catazilo\Product_Presenter::specification_rows( $product_id ) : array();
$has_specs         = ! empty( $spec_rows );

// Key facts: the first specification rows as compact chips near the title.
// Omit empty rows; omit the whole glance box when nothing remains. No colons here.
$glance_html = '';
if ( $has_specs ) {
	$glance_rows  = array_slice( $spec_rows, 0, 4 );
	$glance_items = '';
	foreach ( $glance_rows as $row ) {
		$glance_label = trim( (string) $row['label'] );
		$glance_value = trim( (string) $row['value'] );
		if ( '' === $glance_label || '' === $glance_value ) {
			continue;
		}
		$glance_items .= '<div class="catazilo-glance-item"><dt>' . esc_html( $glance_label ) . '</dt><dd>' . esc_html( $glance_value ) . '</dd></div>';
	}
	if ( '' !== $glance_items ) {
		$glance_html = '<dl class="catazilo-glance">' . $glance_items . '</dl>';
	}
}

$has_header      = in_array( $layout, array( 'stacked', 'editorial' ), true );
$details_as_tabs = in_array( $layout, array( 'split', 'gallery' ), true ) && $has_description && $has_specs;

$article_classes = array( 'catazilo-single', 'catazilo-wrap', 'catazilo-single--' . $layout );
if ( ! $show_gallery ) {
	$article_classes[] = 'is-no-gallery';
}
?>
<article id="post-<?php echo esc_attr( (string) $product_id ); ?>" class="<?php echo esc_attr( implode( ' ', $article_classes ) ); ?>" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>">
	<?php
	if ( ! empty( $settings['show_breadcrumbs'] ) ) {
		catazilo_get_template( 'partials/breadcrumbs.php', array( 'product_id' => $product_id ) );
	}
	?>

	<?php
	// Stacked and Editorial open with a title band. It is printed only when it
	// has content, so a product without a title or summary leaves no empty band.
	$header_main  = $has_header ? $kicker_html . $title_html : '';
	$header_intro = $has_header ? $excerpt_html : '';
	?>
	<?php if ( '' !== $header_main || '' !== $header_intro ) : ?>
		<header class="catazilo-single-header<?php echo '' === $header_intro ? ' is-title-only' : ''; ?>">
			<?php if ( '' !== $header_main ) : ?>
				<div class="catazilo-single-header-main">
					<?php echo wp_kses( $header_main, catazilo_kses_allowed_html() ); ?>
				</div>
			<?php endif; ?>
			<?php if ( '' !== $header_intro ) : ?>
				<div class="catazilo-single-header-intro">
					<?php echo wp_kses( $header_intro, catazilo_kses_allowed_html() ); ?>
				</div>
			<?php endif; ?>
		</header>
	<?php endif; ?>

	<?php
	// Gallery and summary are buffered (hooks fire in the same order as before)
	// so an absent column prints no wrapper, border or grid cell.
	$gallery_html = '';
	if ( $show_gallery ) {
		ob_start();
		do_action( 'catazilo_before_gallery', $product_id );
		catazilo_get_template(
			'product-gallery.php',
			array(
				'product_id' => $product_id,
				'layout'     => $layout,
			)
		);
		do_action( 'catazilo_after_gallery', $product_id );
		$gallery_html = trim( (string) ob_get_clean() );
	}

	switch ( $layout ) {
		case 'stacked':
		case 'editorial':
			$main_html = $glance_html . $meta_html;
			break;
		default:
			$main_html = $kicker_html . $title_html . $excerpt_html . $glance_html . $meta_html;
	}
	ob_start();
	do_action( 'catazilo_before_product_summary', $product_id );
	if ( '' !== $main_html ) {
		echo wp_kses( '<div class="catazilo-summary-main">' . $main_html . '</div>', catazilo_kses_allowed_html() );
	}
	if ( '' !== $actions_html || '' !== $contact_html ) {
		echo wp_kses( '<div class="catazilo-summary-aside">' . $actions_html . $contact_html . '</div>', catazilo_kses_allowed_html() );
	}
	do_action( 'catazilo_after_product_summary', $product_id );
	$summary_html = trim( (string) ob_get_clean() );

	$layout_classes = array( 'catazilo-single-layout' );
	if ( '' === $gallery_html || '' === $summary_html ) {
		$layout_classes[] = 'is-single-column';
	}
	?>
	<?php if ( '' !== $gallery_html || '' !== $summary_html ) : ?>
		<div class="<?php echo esc_attr( implode( ' ', $layout_classes ) ); ?>">
			<?php if ( '' !== $gallery_html ) : ?>
				<div class="catazilo-single-gallery">
					<?php echo wp_kses( $gallery_html, catazilo_kses_allowed_html() ); ?>
				</div>
			<?php endif; ?>
			<?php if ( '' !== $summary_html ) : ?>
				<div class="catazilo-single-summary">
					<?php echo wp_kses( $summary_html, catazilo_kses_allowed_html() ); ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $has_description || $has_specs ) : ?>
		<?php $catazilo_uid = 'catazilo-' . $product_id; ?>
		<div class="catazilo-details <?php echo $details_as_tabs ? 'has-tabs' : 'is-sections'; ?>" data-catazilo-tabs>
			<?php if ( $details_as_tabs ) : ?>
				<div class="catazilo-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Product details', 'catazilo' ); ?>">
					<button type="button" class="catazilo-tab is-active" role="tab" id="<?php echo esc_attr( $catazilo_uid ); ?>-tab-description" aria-controls="<?php echo esc_attr( $catazilo_uid ); ?>-description" aria-selected="true"><?php esc_html_e( 'Description', 'catazilo' ); ?></button>
					<button type="button" class="catazilo-tab" role="tab" id="<?php echo esc_attr( $catazilo_uid ); ?>-tab-specs" aria-controls="<?php echo esc_attr( $catazilo_uid ); ?>-specs" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Specifications', 'catazilo' ); ?></button>
				</div>
			<?php endif; ?>
			<?php if ( $has_description ) : ?>
				<section class="catazilo-panel catazilo-description-panel" id="<?php echo esc_attr( $catazilo_uid ); ?>-description" <?php echo $details_as_tabs ? 'role="tabpanel" aria-labelledby="' . esc_attr( $catazilo_uid ) . '-tab-description"' : 'aria-labelledby="' . esc_attr( $catazilo_uid ) . '-description-title"'; ?>>
					<?php if ( ! $details_as_tabs ) : ?>
						<h2 class="catazilo-panel-title" id="<?php echo esc_attr( $catazilo_uid ); ?>-description-title"><?php esc_html_e( 'Description', 'catazilo' ); ?></h2>
					<?php endif; ?>
					<div class="catazilo-content">
						<?php
						// Stored content is allowlisted with wp_kses_post() inside catazilo_description_html()
						// before the_content runs (embeds/shortcodes). Do not re-kses after the_content.
						echo catazilo_description_html( $description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in catazilo_description_html() via wp_kses_post().
						?>
					</div>
				</section>
			<?php endif; ?>
			<?php if ( $has_specs ) : ?>
				<section class="catazilo-panel catazilo-specs-panel" id="<?php echo esc_attr( $catazilo_uid ); ?>-specs" <?php echo $details_as_tabs ? 'role="tabpanel" aria-labelledby="' . esc_attr( $catazilo_uid ) . '-tab-specs" hidden' : ''; ?>>
					<?php
					do_action( 'catazilo_before_specifications', $product_id );
					catazilo_get_template(
						'product-specifications.php',
						array(
							'product_id'   => $product_id,
							'show_heading' => ! $details_as_tabs,
						)
					);
					do_action( 'catazilo_after_specifications', $product_id );
					?>
				</section>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php
	if ( ! empty( $settings['show_related'] ) ) {
		do_action( 'catazilo_before_related_products', $product_id );
		catazilo_get_template( 'related-products.php', array( 'product_id' => $product_id ) );
		do_action( 'catazilo_after_related_products', $product_id );
	}

	do_action( 'catazilo_after_product_content', $product_id );
	?>
</article>
<?php
catazilo_enqueue_frontend( true, false );
