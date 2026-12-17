<?php
/**
 * Product gallery and full-screen image viewer.
 *
 * Slides are the featured image followed by the gallery images, with repeated
 * attachments/files removed (see catazilo_get_slide_ids()). Media Library items
 * are never modified.
 *
 * The thumbnail rail sits beside the main image on wide Split and Stacked
 * pages, and below it (a filmstrip) on Gallery focus, Editorial and small
 * screens.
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
$layout     = isset( $args['layout'] ) ? sanitize_key( (string) $args['layout'] ) : '';
$thumb_size = 'medium' === $settings['gallery_thumb_size'] ? 'medium' : 'thumbnail';
$title      = get_the_title( $product_id );
$slide_ids  = catazilo_get_slide_ids( $product_id );
if ( empty( $settings['show_gallery'] ) ) {
	$slide_ids = array_slice( $slide_ids, 0, 1 );
}

$slides = array();
foreach ( $slide_ids as $attachment_id ) {
	$display = wp_get_attachment_image_src( $attachment_id, catazilo_image_size( 'gallery' ) );
	$full    = wp_get_attachment_image_src( $attachment_id, 'full' );
	if ( ! is_array( $display ) || empty( $display[0] ) || ! is_array( $full ) || empty( $full[0] ) ) {
		continue;
	}
	$alt      = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
	$thumb    = wp_get_attachment_image_src( $attachment_id, $thumb_size );
	$has_th   = is_array( $thumb ) && ! empty( $thumb[0] );
	$slides[] = array(
		'id'       => (int) $attachment_id,
		'src'      => $display[0],
		'width'    => (int) ( $display[1] ? $display[1] : 1200 ),
		'height'   => (int) ( $display[2] ? $display[2] : 1200 ),
		'srcset'   => (string) wp_get_attachment_image_srcset( $attachment_id, catazilo_image_size( 'gallery' ) ),
		'full'     => $full[0],
		'thumb'    => $has_th ? $thumb[0] : $display[0],
		'thumb_w'  => $has_th && ! empty( $thumb[1] ) ? (int) $thumb[1] : 150,
		'thumb_h'  => $has_th && ! empty( $thumb[2] ) ? (int) $thumb[2] : 150,
		'alt'      => '' !== $alt ? $alt : $title,
		'caption'  => trim( wp_strip_all_tags( (string) wp_get_attachment_caption( $attachment_id ) ) ),
	);
}

if ( ! $slides ) {
	echo '<div class="catazilo-gallery is-empty"><div class="catazilo-gallery-stage"><img class="catazilo-gallery-main is-placeholder" src="' . esc_url( catazilo_placeholder_url() ) . '" alt="" width="800" height="800" /></div></div>';
	return;
}

$count    = count( $slides );
// Split and Stacked: vertical rail beside the photo. Gallery focus and
// Editorial: a filmstrip below it, so the photo keeps the full width.
$rail     = in_array( $layout, array( 'split', 'stacked' ), true ) ? 'vertical' : 'horizontal';
$lightbox = ! empty( $settings['enable_lightbox'] );
$first    = $slides[0];
$uid      = 'catazilo-gallery-' . $product_id;
$sizes    = array(
	'gallery'   => '(max-width: 759px) 94vw, 1280px',
	'stacked'   => '(max-width: 759px) 94vw, 760px',
	'editorial' => '(max-width: 759px) 94vw, 760px',
);
$sizes    = $sizes[ $layout ] ?? '(max-width: 759px) 94vw, 640px';
$classes  = array( 'catazilo-gallery', 'is-rail-' . $rail );
if ( $count > 1 ) {
	$classes[] = 'has-thumbs';
}
$chevron = static function ( $direction, $size = 20 ) {
	$path = 'prev' === $direction ? 'M15 18l-6-6 6-6' : 'M9 18l6-6-6-6';
	$svg  = '<svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $path . '"/></svg>';
	return wp_kses( $svg, catazilo_kses_allowed_svg() );
};
?>
<div id="<?php echo esc_attr( $uid ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-catazilo-fallback="<?php echo esc_url( catazilo_placeholder_url() ); ?>" data-catazilo-lightbox="<?php echo $lightbox ? '1' : '0'; ?>" aria-roledescription="<?php esc_attr_e( 'image gallery', 'catazilo' ); ?>">
	<div class="catazilo-gallery-stage">
		<?php if ( $lightbox ) : ?>
			<button type="button" class="catazilo-gallery-open" aria-haspopup="dialog" data-label="<?php /* translators: %s: image description. */ echo esc_attr__( 'View full screen: %s', 'catazilo' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: image description. */ __( 'View full screen: %s', 'catazilo' ), $first['alt'] ) ); ?>">
		<?php endif; ?>
		<img
			class="catazilo-gallery-main"
			src="<?php echo esc_url( $first['src'] ); ?>"
			<?php if ( $first['srcset'] ) : ?>
				srcset="<?php echo esc_attr( $first['srcset'] ); ?>"
				sizes="<?php echo esc_attr( $sizes ); ?>"
			<?php endif; ?>
			alt="<?php echo esc_attr( $first['alt'] ); ?>"
			width="<?php echo esc_attr( (string) $first['width'] ); ?>"
			height="<?php echo esc_attr( (string) $first['height'] ); ?>"
			fetchpriority="high"
			decoding="async"
		/>
		<?php if ( $lightbox ) : ?>
				<span class="catazilo-gallery-expand" aria-hidden="true"><?php echo wp_kses( '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>', catazilo_kses_allowed_svg() ); ?></span>
			</button>
		<?php endif; ?>
		<?php if ( $count > 1 ) : ?>
			<button type="button" class="catazilo-gallery-nav catazilo-gallery-prev" aria-label="<?php esc_attr_e( 'Previous image', 'catazilo' ); ?>"><?php echo $chevron( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $chevron. ?></button>
			<button type="button" class="catazilo-gallery-nav catazilo-gallery-next" aria-label="<?php esc_attr_e( 'Next image', 'catazilo' ); ?>"><?php echo $chevron( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $chevron. ?></button>
			<span class="catazilo-gallery-count" aria-hidden="true"><span data-catazilo-current>1</span> / <?php echo esc_html( (string) $count ); ?></span>
		<?php endif; ?>
	</div>

	<?php if ( $count > 1 ) : ?>
		<div class="catazilo-gallery-rail">
			<?php // Pointer shortcut only: keyboard users move through the thumbnails with the arrow keys. ?>
			<button type="button" class="catazilo-rail-btn catazilo-rail-prev" tabindex="-1" aria-hidden="true"><?php echo $chevron( 'prev', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $chevron. ?></button>
			<ul class="catazilo-gallery-thumbs" aria-label="<?php esc_attr_e( 'Product images', 'catazilo' ); ?>">
				<?php foreach ( $slides as $index => $slide ) : ?>
					<li>
						<button
							type="button"
							class="catazilo-gallery-thumb<?php echo 0 === $index ? ' is-active' : ''; ?>"
							data-index="<?php echo esc_attr( (string) $index ); ?>"
							data-src="<?php echo esc_url( $slide['src'] ); ?>"
							data-srcset="<?php echo esc_attr( $slide['srcset'] ); ?>"
							data-full="<?php echo esc_url( $slide['full'] ); ?>"
							data-alt="<?php echo esc_attr( $slide['alt'] ); ?>"
							data-caption="<?php echo esc_attr( $slide['caption'] ); ?>"
							data-width="<?php echo esc_attr( (string) $slide['width'] ); ?>"
							data-height="<?php echo esc_attr( (string) $slide['height'] ); ?>"
							aria-label="<?php echo esc_attr( sprintf( /* translators: 1: image number, 2: image count, 3: alt text. */ __( 'Show image %1$d of %2$d: %3$s', 'catazilo' ), $index + 1, $count, $slide['alt'] ) ); ?>"
							aria-pressed="<?php echo 0 === $index ? 'true' : 'false'; ?>"
							tabindex="<?php echo 0 === $index ? '0' : '-1'; ?>"
						><img src="<?php echo esc_url( $slide['thumb'] ); ?>" alt="" width="<?php echo esc_attr( (string) $slide['thumb_w'] ); ?>" height="<?php echo esc_attr( (string) $slide['thumb_h'] ); ?>" loading="lazy" decoding="async" /></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<button type="button" class="catazilo-rail-btn catazilo-rail-next" tabindex="-1" aria-hidden="true"><?php echo $chevron( 'next', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $chevron. ?></button>
		</div>
	<?php else : ?>
		<?php
		// Single featured image: keep slide data for the lightbox/JS without a
		// visible thumb rail. Do not use .catazilo-gallery-thumb here — its
		// display:flex rule would override [hidden] and leave an empty box.
		?>
		<span
			class="catazilo-gallery-slide-data"
			hidden
			data-index="0"
			data-src="<?php echo esc_url( $first['src'] ); ?>"
			data-srcset="<?php echo esc_attr( $first['srcset'] ); ?>"
			data-full="<?php echo esc_url( $first['full'] ); ?>"
			data-alt="<?php echo esc_attr( $first['alt'] ); ?>"
			data-caption="<?php echo esc_attr( $first['caption'] ); ?>"
			data-width="<?php echo esc_attr( (string) $first['width'] ); ?>"
			data-height="<?php echo esc_attr( (string) $first['height'] ); ?>"
		></span>
	<?php endif; ?>
	<p class="catazilo-sr-only" data-catazilo-status aria-live="polite"></p>

	<?php if ( $lightbox ) : ?>
		<dialog class="catazilo-lightbox" aria-label="<?php esc_attr_e( 'Product image viewer', 'catazilo' ); ?>" data-count="<?php echo esc_attr( (string) $count ); ?>">
			<div class="catazilo-lightbox-frame">
				<figure class="catazilo-lightbox-figure">
					<img class="catazilo-lightbox-image" src="" alt="" decoding="async" />
					<figcaption class="catazilo-lightbox-caption" hidden></figcaption>
				</figure>
				<button type="button" class="catazilo-lightbox-close" aria-label="<?php esc_attr_e( 'Close image viewer', 'catazilo' ); ?>"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
				<?php if ( $count > 1 ) : ?>
					<button type="button" class="catazilo-lightbox-prev" aria-label="<?php esc_attr_e( 'Previous image', 'catazilo' ); ?>"><?php echo $chevron( 'prev', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $chevron. ?></button>
					<button type="button" class="catazilo-lightbox-next" aria-label="<?php esc_attr_e( 'Next image', 'catazilo' ); ?>"><?php echo $chevron( 'next', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $chevron. ?></button>
					<p class="catazilo-lightbox-counter" aria-live="polite"></p>
				<?php endif; ?>
			</div>
		</dialog>
	<?php endif; ?>
</div>
<?php
catazilo_enqueue_frontend( true, false );
