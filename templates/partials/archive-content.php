<?php
/**
 * Catalog, category, and tag archive content.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings = catazilo_get_settings();
$term     = get_queried_object();
$layout   = catazilo_resolve_card_style();
$filters  = catazilo_current_filters();
$orderby  = $filters['orderby'] ? $filters['orderby'] : $settings['default_sort'];
$sort_action = get_post_type_archive_link( catazilo_post_type() );
if ( $term instanceof WP_Term && catazilo_taxonomy( 'category' ) === $term->taxonomy ) {
	$term_link = get_term_link( $term );
	if ( ! is_wp_error( $term_link ) ) {
		$sort_action = $term_link;
	}
}

do_action( 'catazilo_before_archive' );
?>
<div class="catazilo-archive catazilo-wrap catazilo-shop catazilo-shop--<?php echo esc_attr( $layout ); ?> catazilo-archive catazilo-layout-<?php echo esc_attr( $layout ); ?>">
	<?php if ( ! empty( $settings['show_breadcrumbs'] ) ) : ?>
		<?php catazilo_get_template( 'partials/breadcrumbs.php' ); ?>
	<?php endif; ?>

	<header class="catazilo-archive-header">
		<?php if ( is_tax( catazilo_taxonomy( 'category' ) ) && $term instanceof WP_Term ) : ?>
			<?php
			if ( ! empty( $settings['show_category_image'] ) ) {
				$image_id = (int) get_term_meta( $term->term_id, catazilo_term_meta_key( 'image_id' ), true );
				if ( $image_id && wp_attachment_is_image( $image_id ) ) {
					echo '<div class="catazilo-category-image">' . wp_get_attachment_image( $image_id, 'large', false, array( 'loading' => 'eager' ) ) . '</div>';
				}
			}
			?>
			<h1 class="catazilo-archive-title"><?php echo esc_html( $term->name ); ?></h1>
			<?php if ( ! empty( $settings['show_category_description'] ) && $term->description ) : ?>
				<div class="catazilo-term-description"><?php echo wp_kses_post( wpautop( $term->description ) ); ?></div>
			<?php endif; ?>
			<?php
			if ( ! empty( $settings['show_subcategories'] ) ) {
				catazilo_get_template( 'partials/subcategories.php', array( 'parent' => $term->term_id ) );
			}
			?>
		<?php elseif ( is_tax( catazilo_taxonomy( 'tag' ) ) && $term instanceof WP_Term ) : ?>
			<h1 class="catazilo-archive-title"><?php echo esc_html( $term->name ); ?></h1>
			<?php if ( $term->description ) : ?>
				<div class="catazilo-term-description"><?php echo wp_kses_post( wpautop( $term->description ) ); ?></div>
			<?php endif; ?>
		<?php else : ?>
			<h1 class="catazilo-archive-title"><?php echo esc_html( $settings['archive_title'] ); ?></h1>
		<?php endif; ?>
	</header>

	<button class="catazilo-mobile-filter-toggle" type="button" aria-expanded="false" aria-controls="catazilo-mobile-filters"><svg class="catazilo-filter-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" clip-rule="evenodd" d="M7.75 17.5C7.75 17.0858 7.41421 16.75 7 16.75H2C1.58579 16.75 1.25 17.0858 1.25 17.5C1.25 17.9142 1.58579 18.25 2 18.25H7C7.41421 18.25 7.75 17.9142 7.75 17.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M16.25 6.5C16.25 6.08579 16.5858 5.75 17 5.75H22C22.4142 5.75 22.75 6.08579 22.75 6.5C22.75 6.91421 22.4142 7.25 22 7.25H17C16.5858 7.25 16.25 6.91421 16.25 6.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M22.75 17.5C22.75 17.0858 22.4142 16.75 22 16.75H13C12.5858 16.75 12.25 17.0858 12.25 17.5C12.25 17.9142 12.5858 18.25 13 18.25H22C22.4142 18.25 22.75 17.9142 22.75 17.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M1.25 6.5C1.25 6.08579 1.58579 5.75 2 5.75H11C11.4142 5.75 11.75 6.08579 11.75 6.5C11.75 6.91421 11.4142 7.25 11 7.25H2C1.58579 7.25 1.25 6.91421 1.25 6.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M10 15.1499C11.2426 15.1499 12.25 16.1573 12.25 17.3999C12.25 18.6425 11.2426 19.6499 10 19.6499C8.75736 19.6499 7.75 18.6425 7.75 17.3999C7.75 16.1573 8.75736 15.1499 10 15.1499ZM13.75 17.3999C13.75 15.3288 12.0711 13.6499 10 13.6499C7.92893 13.6499 6.25 15.3288 6.25 17.3999C6.25 19.471 7.92893 21.1499 10 21.1499C12.0711 21.1499 13.75 19.471 13.75 17.3999Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M14 4.1499C12.7574 4.1499 11.75 5.15726 11.75 6.3999C11.75 7.64254 12.7574 8.6499 14 8.6499C15.2426 8.6499 16.25 7.64254 16.25 6.3999C16.25 5.15726 15.2426 4.1499 14 4.1499ZM10.25 6.3999C10.25 4.32883 11.9289 2.6499 14 2.6499C16.0711 2.6499 17.75 4.32883 17.75 6.3999C17.75 8.47097 16.0711 10.1499 14 10.1499C11.9289 10.1499 10.25 8.47097 10.25 6.3999Z"/></svg> <?php esc_html_e( 'Filters', 'catazilo' ); ?></button>
	<div class="catazilo-mobile-filter-backdrop" aria-hidden="true"></div>
	<div class="catazilo-shop-body">
		<aside class="catazilo-sidebar" id="catazilo-mobile-filters" aria-label="<?php esc_attr_e( 'Product filters', 'catazilo' ); ?>">
            <div class="catazilo-mobile-filter-head"><strong><?php esc_html_e( 'Filter Products', 'catazilo' ); ?></strong><button class="catazilo-mobile-filter-close" type="button" aria-label="<?php esc_attr_e( 'Close filters', 'catazilo' ); ?>">&times;</button></div>
			<h2 class="catazilo-sidebar-title"><svg class="catazilo-filter-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" clip-rule="evenodd" d="M7.75 17.5C7.75 17.0858 7.41421 16.75 7 16.75H2C1.58579 16.75 1.25 17.0858 1.25 17.5C1.25 17.9142 1.58579 18.25 2 18.25H7C7.41421 18.25 7.75 17.9142 7.75 17.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M16.25 6.5C16.25 6.08579 16.5858 5.75 17 5.75H22C22.4142 5.75 22.75 6.08579 22.75 6.5C22.75 6.91421 22.4142 7.25 22 7.25H17C16.5858 7.25 16.25 6.91421 16.25 6.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M22.75 17.5C22.75 17.0858 22.4142 16.75 22 16.75H13C12.5858 16.75 12.25 17.0858 12.25 17.5C12.25 17.9142 12.5858 18.25 13 18.25H22C22.4142 18.25 22.75 17.9142 22.75 17.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M1.25 6.5C1.25 6.08579 1.58579 5.75 2 5.75H11C11.4142 5.75 11.75 6.08579 11.75 6.5C11.75 6.91421 11.4142 7.25 11 7.25H2C1.58579 7.25 1.25 6.91421 1.25 6.5Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M10 15.1499C11.2426 15.1499 12.25 16.1573 12.25 17.3999C12.25 18.6425 11.2426 19.6499 10 19.6499C8.75736 19.6499 7.75 18.6425 7.75 17.3999C7.75 16.1573 8.75736 15.1499 10 15.1499ZM13.75 17.3999C13.75 15.3288 12.0711 13.6499 10 13.6499C7.92893 13.6499 6.25 15.3288 6.25 17.3999C6.25 19.471 7.92893 21.1499 10 21.1499C12.0711 21.1499 13.75 19.471 13.75 17.3999Z"/><path fill-rule="evenodd" clip-rule="evenodd" d="M14 4.1499C12.7574 4.1499 11.75 5.15726 11.75 6.3999C11.75 7.64254 12.7574 8.6499 14 8.6499C15.2426 8.6499 16.25 7.64254 16.25 6.3999C16.25 5.15726 15.2426 4.1499 14 4.1499ZM10.25 6.3999C10.25 4.32883 11.9289 2.6499 14 2.6499C16.0711 2.6499 17.75 4.32883 17.75 6.3999C17.75 8.47097 16.0711 10.1499 14 10.1499C11.9289 10.1499 10.25 8.47097 10.25 6.3999Z"/></svg> <span><?php esc_html_e( 'Filter', 'catazilo' ); ?></span></h2>
			<?php catazilo_get_template( 'partials/catalog-toolbar.php' ); ?>
		</aside>
		<div class="catazilo-shop-main">

	<?php if ( have_posts() ) : ?>
		<?php
		global $wp_query;
		$catazilo_total = isset( $wp_query->found_posts ) ? (int) $wp_query->found_posts : 0;
		$catazilo_per   = (int) $wp_query->get( 'posts_per_page' );
		$catazilo_page  = max( 1, (int) get_query_var( 'paged' ) );
		?>
		<div class="catazilo-shop-bar">
		<p class="catazilo-result-count" role="status">
			<?php
			if ( $catazilo_total < 1 ) {
				esc_html_e( 'Showing 0 results', 'catazilo' );
			} elseif ( 1 === $catazilo_total ) {
				esc_html_e( 'Showing the single result', 'catazilo' );
			} elseif ( $catazilo_per < 1 || $catazilo_total <= $catazilo_per ) {
				/* translators: %d: number of results. */
				echo esc_html( sprintf( __( 'Showing all %d results', 'catazilo' ), $catazilo_total ) );
			} else {
				$catazilo_first = ( ( $catazilo_page - 1 ) * $catazilo_per ) + 1;
				$catazilo_last  = min( $catazilo_total, $catazilo_page * $catazilo_per );
				/* translators: 1: first result shown, 2: last result shown, 3: total results. */
				echo esc_html( sprintf( __( 'Showing %1$d–%2$d of %3$d results', 'catazilo' ), $catazilo_first, $catazilo_last, $catazilo_total ) );
			}
			?>
		</p>
		<form class="catazilo-sort" method="get" action="<?php echo esc_url( $sort_action ? $sort_action : '' ); ?>">
			<?php if ( '' !== $filters['cz_q'] ) : ?><input type="hidden" name="cz_q" value="<?php echo esc_attr( $filters['cz_q'] ); ?>" /><?php endif; ?>
			<?php if ( '' !== $filters['cz_cat'] && ! is_tax( catazilo_taxonomy( 'category' ) ) ) : ?><input type="hidden" name="cz_cat" value="<?php echo esc_attr( $filters['cz_cat'] ); ?>" /><?php endif; ?>
			<?php foreach ( (array) $filters['cz_tag'] as $filter_slug ) : ?>
				<input type="hidden" name="cz_tag[]" value="<?php echo esc_attr( $filter_slug ); ?>" />
			<?php endforeach; ?>
			<?php foreach ( (array) $filters['cz_brand'] as $filter_slug ) : ?>
				<input type="hidden" name="cz_brand[]" value="<?php echo esc_attr( $filter_slug ); ?>" />
			<?php endforeach; ?>
			<?php if ( ! is_tax( catazilo_taxonomy( 'category' ) ) ) : ?>
				<?php foreach ( (array) $filters['cz_category'] as $filter_slug ) : ?>
					<input type="hidden" name="cz_category[]" value="<?php echo esc_attr( $filter_slug ); ?>" />
				<?php endforeach; ?>
			<?php endif; ?>
			<?php foreach ( $filters['cz_attr'] as $attr_key => $attr_values ) : ?>
				<?php foreach ( (array) $attr_values as $attr_value ) : ?>
					<input type="hidden" name="cz_attr[<?php echo esc_attr( $attr_key ); ?>][]" value="<?php echo esc_attr( $attr_value ); ?>" />
				<?php endforeach; ?>
			<?php endforeach; ?>
			<label>
				<span class="catazilo-sr-only"><?php esc_html_e( 'Sort products', 'catazilo' ); ?></span>
				<select name="orderby">
					<?php foreach ( catazilo_sort_options() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $orderby, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</form>
		</div>
		<div class="catazilo-grid catazilo-product-grid catazilo-grid--<?php echo esc_attr( $layout ); ?>" style="<?php echo esc_attr( catazilo_grid_style() ); ?>">
			<?php
			while ( have_posts() ) :
				the_post();
				$catazilo_rendered = isset( $catazilo_rendered ) ? $catazilo_rendered : array();
				// A product is rendered once per page even if a third-party query
				// filter (JOIN without GROUP BY) returns the same row twice.
				if ( isset( $catazilo_rendered[ get_the_ID() ] ) ) {
					continue;
				}
				$catazilo_rendered[ get_the_ID() ] = true;
				catazilo_get_template(
					'content-product.php',
					array(
						'product_id' => get_the_ID(),
						'card_style' => $layout,
					)
				);
			endwhile;
			?>
		</div>
		<?php if ( ! empty( $settings['show_pagination'] ) ) : ?>
			<nav class="catazilo-pagination" aria-label="<?php esc_attr_e( 'Products pagination', 'catazilo' ); ?>">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						array(
							'type'      => 'list',
							'prev_text' => __( 'Previous', 'catazilo' ),
							'next_text' => __( 'Next', 'catazilo' ),
						)
					)
				);
				?>
			</nav>
		<?php endif; ?>
	<?php else : ?>
		<p class="catazilo-empty" role="status"><?php esc_html_e( 'No products found.', 'catazilo' ); ?></p>
	<?php endif; ?>
		</div>
	</div>
</div>
<?php
do_action( 'catazilo_after_archive' );
