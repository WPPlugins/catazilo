<?php
/**
 * Settings → Shortcode Generator panel. Included by settings.php, which
 * provides the panel and card helpers.
 *
 * Generator controls have no name attribute, so they are never submitted
 * with the settings form and never mark it as changed.
 *
 * @package Catazilo
 *
 * @var callable $panel_open
 * @var callable $card_open
 * @var callable $card_close
 * @var callable $field_open
 * @var callable $field_close
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sg_terms = static function ( $taxonomy ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return array();
	}
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	return Catazilo\Filter_Sidebar::sort_terms( $terms, 'asc' );
};

$sg_category_options = static function () {
	$out   = array();
	$terms = get_terms(
		array(
			'taxonomy'   => catazilo_taxonomy( 'category' ),
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) || ! $terms ) {
		return $out;
	}
	$by_parent = array();
	foreach ( $terms as $term ) {
		$by_parent[ (int) $term->parent ][] = $term;
	}
	$walk = static function ( $parent, $depth ) use ( &$walk, &$out, $by_parent ) {
		if ( empty( $by_parent[ $parent ] ) ) {
			return;
		}
		foreach ( Catazilo\Filter_Sidebar::sort_terms( $by_parent[ $parent ], 'asc' ) as $term ) {
			$out[] = array( $term, $depth );
			$walk( (int) $term->term_id, $depth + 1 );
		}
	};
	$walk( 0, 0 );
	return $out;
};

$sg_settings = catazilo_get_settings();

$sg_term_options = static function ( $terms, $depths = array() ) {
	$out = array();
	foreach ( $terms as $term ) {
		$out[] = array(
			'value' => $term->slug,
			'label' => $term->name,
			'count' => (int) $term->count,
			'depth' => (int) ( $depths[ $term->term_id ] ?? 0 ),
		);
	}
	return $out;
};

// Restriction groups: every taxonomy a [catazilo] scope accepts. Values
// are term slugs; several values in one group mean "any of these" (OR) and
// several groups must all match (AND), exactly as the shortcode applies them.
$sg_groups = array();
$sg_groups[] = array(
	'key'     => 'brand',
	'label'   => catazilo_catalog_label( 'vendor_singular' ),
	'all'     => __( 'All brands', 'catazilo' ),
	'options' => $sg_term_options( $sg_terms( catazilo_taxonomy( 'brand' ) ) ),
);
$sg_category_terms  = array();
$sg_category_depths = array();
foreach ( $sg_category_options() as $row ) {
	list( $term, $depth ) = $row;
	$sg_category_terms[]                       = $term;
	$sg_category_depths[ (int) $term->term_id ] = $depth;
}
$sg_groups[] = array(
	'key'     => 'category',
	'label'   => catazilo_catalog_label( 'collection_singular' ),
	'all'     => __( 'All categories', 'catazilo' ),
	'options' => $sg_term_options( $sg_category_terms, $sg_category_depths ),
	'note'    => __( 'Includes subcategories.', 'catazilo' ),
);
$sg_groups[] = array(
	'key'     => 'tag',
	'label'   => __( 'Tag', 'catazilo' ),
	'all'     => __( 'All tags', 'catazilo' ),
	'options' => $sg_term_options( $sg_terms( catazilo_taxonomy( 'tag' ) ) ),
);
// Attribute slugs that are also shortcode options cannot be written as
// slug="..." (color and collection are mapped to their attributes by name).
$sg_reserved = array_diff( array_keys( Catazilo\Catalog_Shortcode::defaults() ), array( 'color', 'collection' ) );
foreach ( Catazilo\Attribute_Registry::all() as $sg_attribute ) {
	$sg_slug = (string) $sg_attribute['slug'];
	if ( in_array( $sg_slug, $sg_reserved, true ) ) {
		continue;
	}
	$sg_groups[] = array(
		'key'     => $sg_slug,
		'label'   => (string) $sg_attribute['name'],
		/* translators: %s: attribute name. */
		'all'     => sprintf( __( 'Any %s', 'catazilo' ), strtolower( (string) $sg_attribute['name'] ) ),
		'options' => $sg_term_options( $sg_terms( Catazilo\Attribute_Registry::taxonomy( $sg_slug ) ) ),
	);
}
$sg_groups = array_values(
	array_filter(
		$sg_groups,
		static function ( $group ) {
			return ! empty( $group['options'] );
		}
	)
);
?>
<?php $panel_open( 'shortcodes' ); ?>
	<?php $card_open( __( 'Build a catalog shortcode', 'catazilo' ), __( 'Choose what the catalog shows. The shortcode updates as you go; paste it into any page, post, Elementor Shortcode widget or template (do_shortcode). Filters chosen here are fixed: visitors can narrow the results but never see products outside them.', 'catazilo' ) ); ?>
		<div class="catazilo-admin-sg" data-catazilo-admin-sg data-default-width="<?php echo esc_attr( (string) $sg_settings['hub_max_width'] ); ?>">
			<?php if ( $sg_groups ) : ?>
				<div class="catazilo-admin-sg-scope">
					<div class="catazilo-admin-sg-scope-head">
						<p class="catazilo-admin-sg-scope-title"><?php esc_html_e( 'Show only products matching', 'catazilo' ); ?></p>
						<p class="catazilo-admin-help"><?php esc_html_e( 'Pick any number of groups and values. Values in one group: any of them. Different groups: all of them.', 'catazilo' ); ?></p>
					</div>
					<div class="catazilo-admin-sg-groups">
						<?php foreach ( $sg_groups as $sg_group ) : ?>
							<?php $sg_id = 'catazilo-admin-ms-' . sanitize_html_class( $sg_group['key'] ); ?>
							<div class="catazilo-admin-ms" data-catazilo-admin-ms data-sg-group="<?php echo esc_attr( $sg_group['key'] ); ?>" data-group-label="<?php echo esc_attr( $sg_group['label'] ); ?>" data-all-label="<?php echo esc_attr( $sg_group['all'] ); ?>">
								<span class="catazilo-admin-ms-label" id="<?php echo esc_attr( $sg_id ); ?>-label"><?php echo esc_html( $sg_group['label'] ); ?></span>
								<button type="button" class="catazilo-admin-ms-trigger" id="<?php echo esc_attr( $sg_id ); ?>-trigger" aria-expanded="false" aria-controls="<?php echo esc_attr( $sg_id ); ?>-pop" aria-labelledby="<?php echo esc_attr( $sg_id ); ?>-label <?php echo esc_attr( $sg_id ); ?>-trigger">
									<span class="catazilo-admin-ms-value" data-ms-value><?php echo esc_html( $sg_group['all'] ); ?></span>
									<span class="catazilo-admin-ms-badge" data-ms-badge hidden></span>
									<span class="catazilo-admin-ms-caret" aria-hidden="true"></span>
								</button>
								<div class="catazilo-admin-ms-pop" id="<?php echo esc_attr( $sg_id ); ?>-pop" role="group" aria-labelledby="<?php echo esc_attr( $sg_id ); ?>-label" hidden>
									<?php if ( count( $sg_group['options'] ) > 6 ) : ?>
										<div class="catazilo-admin-ms-search-wrap">
											<input type="search" class="catazilo-admin-ms-search" autocomplete="off" placeholder="<?php esc_attr_e( 'Search…', 'catazilo' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: group name. */ __( 'Search %s', 'catazilo' ), $sg_group['label'] ) ); ?>" />
										</div>
									<?php endif; ?>
									<div class="catazilo-admin-ms-tools">
										<button type="button" class="catazilo-admin-ms-tool" data-ms-all><?php esc_html_e( 'Select all', 'catazilo' ); ?></button>
										<button type="button" class="catazilo-admin-ms-tool" data-ms-clear><?php esc_html_e( 'Clear selected', 'catazilo' ); ?></button>
										<span class="catazilo-admin-ms-count" data-ms-count aria-live="polite"></span>
									</div>
									<ul class="catazilo-admin-ms-list">
										<?php foreach ( $sg_group['options'] as $sg_option ) : ?>
											<li class="catazilo-admin-ms-option" data-name="<?php echo esc_attr( strtolower( remove_accents( $sg_option['label'] ) ) ); ?>" style="<?php echo $sg_option['depth'] ? esc_attr( '--catazilo-admin-ms-depth:' . (int) $sg_option['depth'] ) : ''; ?>">
												<label>
													<input type="checkbox" value="<?php echo esc_attr( $sg_option['value'] ); ?>" data-label="<?php echo esc_attr( $sg_option['label'] ); ?>" />
													<span class="catazilo-admin-ms-name"><?php echo esc_html( $sg_option['label'] ); ?></span>
													<span class="catazilo-admin-ms-num"><?php echo esc_html( (string) $sg_option['count'] ); ?></span>
												</label>
											</li>
										<?php endforeach; ?>
									</ul>
									<p class="catazilo-admin-ms-empty" hidden><?php esc_html_e( 'No matching values.', 'catazilo' ); ?></p>
									<?php if ( ! empty( $sg_group['note'] ) ) : ?>
										<p class="catazilo-admin-ms-note"><?php echo esc_html( $sg_group['note'] ); ?></p>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="catazilo-admin-sg-chips" data-sg-chips aria-label="<?php esc_attr_e( 'Selected restrictions', 'catazilo' ); ?>" data-remove-label="<?php /* translators: 1: group, 2: value. */ esc_attr_e( 'Remove %1$s: %2$s', 'catazilo' ); ?>" data-clear-label="<?php esc_attr_e( 'Clear all', 'catazilo' ); ?>"></div>
				</div>
			<?php endif; ?>
			<div class="catazilo-admin-sg-grid">
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-limit"><?php esc_html_e( 'Products per page', 'catazilo' ); ?></label>
					<input class="catazilo-admin-input catazilo-admin-size-xs" type="number" id="catazilo-admin-sg-limit" data-sg="limit" min="1" max="100" value="12" />
				</div>
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-columns"><?php esc_html_e( 'Columns (desktop)', 'catazilo' ); ?></label>
					<input class="catazilo-admin-input catazilo-admin-size-xs" type="number" id="catazilo-admin-sg-columns" data-sg="columns" min="1" max="6" value="3" />
				</div>
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-layout"><?php esc_html_e( 'Card design', 'catazilo' ); ?></label>
					<span class="catazilo-admin-select-wrap"><select class="catazilo-admin-select" id="catazilo-admin-sg-layout" data-sg="layout">
						<option value=""><?php esc_html_e( 'Catalog default', 'catazilo' ); ?></option>
						<?php foreach ( catazilo_card_styles() as $layout_key => $layout_label ) : ?>
							<option value="<?php echo esc_attr( $layout_key ); ?>"><?php echo esc_html( $layout_label ); ?></option>
						<?php endforeach; ?>
					</select></span>
				</div>
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-orderby"><?php esc_html_e( 'Sort by', 'catazilo' ); ?></label>
					<span class="catazilo-admin-select-wrap"><select class="catazilo-admin-select" id="catazilo-admin-sg-orderby" data-sg="orderby">
						<option value=""><?php esc_html_e( 'Catalog default', 'catazilo' ); ?></option>
						<option value="title"><?php esc_html_e( 'Title', 'catazilo' ); ?></option>
						<option value="date"><?php esc_html_e( 'Date', 'catazilo' ); ?></option>
						<option value="menu_order"><?php esc_html_e( 'Menu order', 'catazilo' ); ?></option>
					</select></span>
				</div>
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-order"><?php esc_html_e( 'Order', 'catazilo' ); ?></label>
					<span class="catazilo-admin-select-wrap"><select class="catazilo-admin-select" id="catazilo-admin-sg-order" data-sg="order">
						<option value="ASC"><?php esc_html_e( 'Ascending (A–Z, oldest first)', 'catazilo' ); ?></option>
						<option value="DESC"><?php esc_html_e( 'Descending (Z–A, newest first)', 'catazilo' ); ?></option>
					</select></span>
				</div>
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-container"><?php esc_html_e( 'Container', 'catazilo' ); ?></label>
					<span class="catazilo-admin-select-wrap"><select class="catazilo-admin-select" id="catazilo-admin-sg-container" data-sg="container">
						<option value="boxed"><?php esc_html_e( 'Boxed (centered, maximum width)', 'catazilo' ); ?></option>
						<option value="full"><?php esc_html_e( 'Full width', 'catazilo' ); ?></option>
					</select></span>
				</div>
				<div class="catazilo-admin-mini-field">
					<label for="catazilo-admin-sg-max-width"><?php esc_html_e( 'Maximum width', 'catazilo' ); ?></label>
					<input class="catazilo-admin-input catazilo-admin-size-sm" type="text" id="catazilo-admin-sg-max-width" data-sg="max_width" value="<?php echo esc_attr( $sg_settings['hub_max_width'] . 'px' ); ?>" pattern="\d{2,4}(px|rem|em|%|vw)?" spellcheck="false" />
				</div>
			</div>
			<div class="catazilo-admin-sg-switches">
				<label class="catazilo-admin-sg-check"><input type="checkbox" data-sg="filters" checked /> <?php esc_html_e( 'Show the filter sidebar', 'catazilo' ); ?></label>
				<label class="catazilo-admin-sg-check"><input type="checkbox" data-sg="pagination" checked /> <?php esc_html_e( 'Show pagination', 'catazilo' ); ?></label>
			</div>

			<div class="catazilo-admin-sg-output">
				<span class="catazilo-admin-label-text" id="catazilo-admin-sg-code-label"><?php esc_html_e( 'Your shortcode', 'catazilo' ); ?></span>
				<div class="catazilo-admin-copy">
					<code class="catazilo-admin-copy-value" id="catazilo-admin-sg-code" data-sg-code aria-labelledby="catazilo-admin-sg-code-label">[catazilo]</code>
					<button type="button" class="catazilo-admin-btn catazilo-admin-btn-secondary" data-catazilo-admin-copy="[catazilo]" data-sg-copy><?php \Catazilo\Admin_Screens::icon( 'copy' ); ?><span><?php esc_html_e( 'Copy Shortcode', 'catazilo' ); ?></span></button>
				</div>
			</div>

			<div class="catazilo-admin-sg-preview" aria-live="polite">
				<div class="catazilo-admin-sg-mini" data-sg-mini aria-hidden="true">
					<div class="catazilo-admin-sg-mini-side"></div>
					<div class="catazilo-admin-sg-mini-grid" data-sg-mini-grid></div>
				</div>
				<div class="catazilo-admin-sg-summary">
					<p class="catazilo-admin-sg-summary-title"><?php esc_html_e( 'Preview', 'catazilo' ); ?></p>
					<ul data-sg-summary></ul>
					<p class="catazilo-admin-sg-count" data-sg-count></p>
				</div>
			</div>
			<input type="hidden" data-sg-nonce value="<?php echo esc_attr( wp_create_nonce( 'catazilo_hub_preview' ) ); ?>" />
		</div>
	<?php $card_close(); ?>

	<?php $card_open( __( 'Shortcode reference', 'catazilo' ), __( 'All attributes are optional. Several shortcodes can be used on one page; each keeps its own filters, sorting and pagination.', 'catazilo' ) ); ?>
		<table class="widefat striped catazilo-admin-sg-table">
			<thead><tr><th><?php esc_html_e( 'Attribute', 'catazilo' ); ?></th><th><?php esc_html_e( 'Example', 'catazilo' ); ?></th><th><?php esc_html_e( 'Behavior', 'catazilo' ); ?></th></tr></thead>
			<tbody>
				<?php
				$sg_reference = array(
					array( 'brand', 'brand="bjelin"', __( 'Only products of these brands (slugs, comma-separated for several).', 'catazilo' ) ),
					array( 'category', 'category="vinyl,laminate"', __( 'Only products in these categories or their subcategories (slugs, comma-separated).', 'catazilo' ) ),
					array( 'color', 'color="beige,gray"', __( 'Only products with any of these Color values.', 'catazilo' ) ),
					array( 'collection', 'collection="premium"', __( 'A "collection" attribute value when that attribute exists; otherwise the same as category.', 'catazilo' ) ),
					array( 'tag', 'tag="waterproof"', __( 'Only products with any of these tags.', 'catazilo' ) ),
					array( __( 'any attribute slug', 'catazilo' ), 'thickness="5-mm,6-mm"', __( 'Only products with any of these attribute values. Different attributes, brands and categories must all match.', 'catazilo' ) ),
					array( 'filters', 'filters="yes"', __( 'yes: filter sidebar with search. no: products use the full width.', 'catazilo' ) ),
					array( 'limit', 'limit="12"', __( 'Products per page (1–100).', 'catazilo' ) ),
					array( 'columns', 'columns="3"', __( 'Desktop columns (1–6). Tablet and mobile follow the Catalog settings.', 'catazilo' ) ),
					array( 'layout', 'layout="minimal"', __( 'Card design: minimal, modern, editorial or showcase.', 'catazilo' ) ),
					array( 'orderby / order', 'orderby="title" order="ASC"', __( 'title, date or menu_order; ASC or DESC.', 'catazilo' ) ),
					array( 'container', 'container="boxed"', __( 'boxed (centered) or full (no maximum width).', 'catazilo' ) ),
					array( 'max_width', 'max_width="1280px"', __( 'Maximum width of a boxed catalog (px, rem, em, %, vw).', 'catazilo' ) ),
					array( 'pagination', 'pagination="yes"', __( 'Show page links when there are more products than the limit.', 'catazilo' ) ),
					array( 'search / sorting', 'search="no"', __( 'Hide the search field or the sort menu (both shown by default).', 'catazilo' ) ),
					array( 'filter_sort', 'filter_sort="desc"', __( 'Filter value order for this catalog: asc (A to Z) or desc (Z to A).', 'catazilo' ) ),
				);
				foreach ( $sg_reference as $sg_row ) :
					?>
					<tr><td><code><?php echo esc_html( $sg_row[0] ); ?></code></td><td><code><?php echo esc_html( $sg_row[1] ); ?></code></td><td><?php echo esc_html( $sg_row[2] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php $card_close(); ?>

	<?php $card_open( __( 'Shortcode defaults', 'catazilo' ) ); ?>
		<?php $field_open( __( 'Default maximum width', 'catazilo' ), 'catazilo-admin-hub-max-width', __( 'Used by [catazilo] when max_width is not set.', 'catazilo' ) ); ?>
			<?php
			$input(
				'hub_max_width',
				array(
					'type' => 'number',
					'min'  => 320,
					'max'  => 2560,
					'unit' => 'px',
					'size' => 'sm',
				)
			);
			?>
		<?php $field_close(); ?>
	<?php $card_close(); ?>
</section>
