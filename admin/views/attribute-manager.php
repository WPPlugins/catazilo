<?php
/**
 * Attribute management view.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$attributes = Catazilo\Attribute_Registry::all();
$editing    = null;
if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$editing = Catazilo\Attribute_Registry::get( sanitize_title( wp_unslash( $_GET['edit'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
?>
<div class="wrap catazilo-admin catazilo-attributes-page">
	<div class="catazilo-page-heading"><div><p class="catazilo-settings-eyebrow"><?php esc_html_e( 'Catazilo / Catalog', 'catazilo' ); ?></p><h1><?php esc_html_e( 'Attributes', 'catazilo' ); ?></h1><p><?php esc_html_e( 'Create product specifications and choose which ones visitors can use as filters.', 'catazilo' ); ?></p></div></div>

	<div class="catazilo-split">
		<div>
			<h2><?php echo esc_html( $editing ? __( 'Edit attribute', 'catazilo' ) : __( 'Add attribute', 'catazilo' ) ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'catazilo_save_attribute' ); ?>
				<input type="hidden" name="catazilo_attribute_action" value="save" />
				<input type="hidden" name="original_slug" value="<?php echo esc_attr( $editing['slug'] ?? '' ); ?>" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="catazilo-attr-name"><?php esc_html_e( 'Name', 'catazilo' ); ?></label></th>
						<td>
							<input required class="regular-text" id="catazilo-attr-name" name="name" type="text" value="<?php echo esc_attr( $editing['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Size', 'catazilo' ); ?>" />
							<p class="description"><?php esc_html_e( 'The attribute title, for example Size. Values such as L, M, and XL are added below.', 'catazilo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="catazilo-attr-filter-label"><?php esc_html_e( 'Filter label', 'catazilo' ); ?></label></th>
						<td>
							<input class="regular-text" id="catazilo-attr-filter-label" name="filter_label" type="text" value="<?php echo esc_attr( $editing['filter_label'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Available sizes', 'catazilo' ); ?>" />
							<p class="description"><?php esc_html_e( 'Optional full heading in the filter sidebar. Leave empty to use the attribute title with the heading prefix from Settings.', 'catazilo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="catazilo-attr-slug"><?php esc_html_e( 'Slug', 'catazilo' ); ?></label></th>
						<td>
							<input class="regular-text" id="catazilo-attr-slug" name="slug" type="text" maxlength="20" value="<?php echo esc_attr( $editing['slug'] ?? '' ); ?>" <?php disabled( (bool) $editing ); ?> />
							<?php if ( $editing ) : ?>
								<input type="hidden" name="slug" value="<?php echo esc_attr( $editing['slug'] ); ?>" />
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Used internally. It cannot be changed after the attribute is created. Maximum 20 characters.', 'catazilo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="catazilo-attr-position"><?php esc_html_e( 'Display order', 'catazilo' ); ?></label></th>
						<td><input id="catazilo-attr-position" name="position" type="number" min="0" value="<?php echo esc_attr( (string) ( $editing['position'] ?? count( $attributes ) ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Visibility', 'catazilo' ); ?></th>
						<td>
							<label><input type="checkbox" name="visible" value="1" <?php checked( ! $editing || ! empty( $editing['visible'] ) ); ?> /> <?php esc_html_e( 'Visible on product pages by default', 'catazilo' ); ?></label><br />
							<label><input type="checkbox" name="filterable" value="1" <?php checked( ! $editing || ! empty( $editing['filterable'] ) ); ?> /> <?php esc_html_e( 'Allow visitors to filter by this attribute', 'catazilo' ); ?></label>
						</td>
					</tr>
				</table>
				<?php if ( $editing ) : ?>
					<?php
					$taxonomy = Catazilo\Attribute_Registry::taxonomy( $editing['slug'] );
					$terms    = taxonomy_exists( $taxonomy ) ? get_terms(
						array(
							'taxonomy'   => $taxonomy,
							'hide_empty' => false,
						)
					) : array();
					$terms    = is_array( $terms ) ? Catazilo\Filter_Sidebar::sort_terms( $terms, 'asc' ) : array();
					?>
					<section class="catazilo-values" data-catazilo-values data-attribute="<?php echo esc_attr( $editing['slug'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( Catazilo\Attribute_Value_Manager::NONCE ) ); ?>" aria-labelledby="catazilo-values-title">
						<div class="catazilo-values-head">
							<h3 id="catazilo-values-title"><?php esc_html_e( 'Values', 'catazilo' ); ?> <span class="catazilo-values-total" data-values-total><?php echo esc_html( (string) count( $terms ) ); ?></span></h3>
							<p class="description"><?php esc_html_e( 'Rename, delete or add values. Changes are saved immediately. Renaming keeps the value on every product; deleting removes it from products, but the products themselves are kept.', 'catazilo' ); ?></p>
						</div>

						<div class="catazilo-values-toolbar">
							<label class="catazilo-values-all"><input type="checkbox" data-values-all /> <span><?php esc_html_e( 'Select all', 'catazilo' ); ?></span></label>
							<label class="screen-reader-text" for="catazilo-values-bulk"><?php esc_html_e( 'Bulk actions', 'catazilo' ); ?></label>
							<select id="catazilo-values-bulk" data-values-bulk>
								<option value=""><?php esc_html_e( 'Bulk actions', 'catazilo' ); ?></option>
								<option value="edit"><?php esc_html_e( 'Edit selected', 'catazilo' ); ?></option>
								<option value="delete"><?php esc_html_e( 'Delete selected', 'catazilo' ); ?></option>
							</select>
							<button type="button" class="button" data-values-apply><?php esc_html_e( 'Apply', 'catazilo' ); ?></button>
							<span class="catazilo-values-selected" data-values-selected></span>
							<span class="catazilo-values-search">
								<span class="dashicons dashicons-search" aria-hidden="true"></span>
								<input type="search" data-values-search placeholder="<?php esc_attr_e( 'Search values…', 'catazilo' ); ?>" aria-label="<?php esc_attr_e( 'Search values', 'catazilo' ); ?>" />
							</span>
						</div>

						<div class="catazilo-values-bulkbar" data-values-bulkbar hidden>
							<span><?php esc_html_e( 'Editing several values. Change the names, then save them together.', 'catazilo' ); ?></span>
							<button type="button" class="button button-primary" data-values-save-all><?php esc_html_e( 'Save changes', 'catazilo' ); ?></button>
							<button type="button" class="button" data-values-cancel-all><?php esc_html_e( 'Cancel', 'catazilo' ); ?></button>
						</div>

						<ul class="catazilo-values-list" data-values-list data-edit-label="<?php esc_attr_e( 'Edit', 'catazilo' ); ?>" data-save-label="<?php esc_attr_e( 'Save', 'catazilo' ); ?>" data-cancel-label="<?php esc_attr_e( 'Cancel', 'catazilo' ); ?>" data-delete-label="<?php esc_attr_e( 'Delete', 'catazilo' ); ?>" data-products-one="<?php esc_attr_e( '1 product', 'catazilo' ); ?>" data-products-many="<?php /* translators: %d: number of products. */ esc_attr_e( '%d products', 'catazilo' ); ?>" data-products-none="<?php esc_attr_e( 'Not used', 'catazilo' ); ?>" data-confirm-one="<?php /* translators: 1: value name, 2: number of products. */ esc_attr_e( 'Delete "%1$s"? It is removed from %2$d product(s). The products are kept.', 'catazilo' ); ?>" data-confirm-many="<?php /* translators: 1: number of values, 2: number of products. */ esc_attr_e( 'Delete %1$d values? They are removed from %2$d product assignment(s). The products are kept.', 'catazilo' ); ?>" data-none-selected="<?php esc_attr_e( 'Select at least one value first.', 'catazilo' ); ?>" data-selected-label="<?php /* translators: %d: number of selected values. */ esc_attr_e( '%d selected', 'catazilo' ); ?>">
							<?php foreach ( $terms as $term ) : ?>
								<?php $term_data = Catazilo\Attribute_Value_Manager::term_data( $term ); ?>
								<li class="catazilo-value" data-id="<?php echo esc_attr( (string) $term_data['id'] ); ?>" data-name="<?php echo esc_attr( $term_data['name'] ); ?>" data-count="<?php echo esc_attr( (string) $term_data['count'] ); ?>" data-slug="<?php echo esc_attr( $term_data['slug'] ); ?>">
									<input type="checkbox" class="catazilo-value-select" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: value name. */ __( 'Select %s', 'catazilo' ), $term_data['name'] ) ); ?>" />
									<span class="catazilo-value-main">
										<span class="catazilo-value-name"><?php echo esc_html( $term_data['name'] ); ?></span>
										<input type="text" class="catazilo-value-input" value="<?php echo esc_attr( $term_data['name'] ); ?>" aria-label="<?php esc_attr_e( 'Value name', 'catazilo' ); ?>" hidden />
										<span class="catazilo-value-meta"><code><?php echo esc_html( $term_data['slug'] ); ?></code> · <span class="catazilo-value-count"><?php echo esc_html( 0 === $term_data['count'] ? __( 'Not used', 'catazilo' ) : sprintf( /* translators: %d: number of products. */ _n( '%d product', '%d products', $term_data['count'], 'catazilo' ), $term_data['count'] ) ); ?></span></span>
									</span>
									<span class="catazilo-value-actions">
										<button type="button" class="button-link" data-value-edit><?php esc_html_e( 'Edit', 'catazilo' ); ?></button>
										<button type="button" class="button button-small button-primary" data-value-save hidden><?php esc_html_e( 'Save', 'catazilo' ); ?></button>
										<button type="button" class="button button-small" data-value-cancel hidden><?php esc_html_e( 'Cancel', 'catazilo' ); ?></button>
										<button type="button" class="button-link button-link-delete" data-value-delete><?php esc_html_e( 'Delete', 'catazilo' ); ?></button>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
						<p class="catazilo-values-empty" data-values-empty<?php echo $terms ? ' hidden' : ''; ?>><?php esc_html_e( 'No values yet. Add the first ones below.', 'catazilo' ); ?></p>
						<p class="catazilo-values-nomatch" data-values-nomatch hidden><?php esc_html_e( 'No values match your search.', 'catazilo' ); ?></p>

						<div class="catazilo-values-add">
							<label for="catazilo-attr-new-values"><?php esc_html_e( 'Add values, one per line', 'catazilo' ); ?></label>
							<textarea id="catazilo-attr-new-values" name="new_values" rows="3" class="large-text" placeholder="L&#10;M&#10;XL"></textarea>
							<div class="catazilo-values-add-row">
								<button type="button" class="button button-secondary" data-values-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Add values', 'catazilo' ); ?></button>
								<span class="description"><?php esc_html_e( 'Existing names are reused, never duplicated.', 'catazilo' ); ?></span>
							</div>
						</div>
						<p class="catazilo-values-status" data-values-status role="status" aria-live="polite"></p>
					</section>
				<?php endif; ?>
				<?php submit_button( $editing ? __( 'Update attribute', 'catazilo' ) : __( 'Add attribute', 'catazilo' ) ); ?>
			</form>
		</div>
		<div>
			<h2><?php esc_html_e( 'Existing attributes', 'catazilo' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'catazilo' ); ?></th>
						<th><?php esc_html_e( 'Slug', 'catazilo' ); ?></th>
						<th><?php esc_html_e( 'Values', 'catazilo' ); ?></th>
						<th><?php esc_html_e( 'Visible', 'catazilo' ); ?></th>
						<th><?php esc_html_e( 'Filter', 'catazilo' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'catazilo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( $attributes ) : ?>
						<?php foreach ( $attributes as $attribute ) : ?>
							<?php
							$list_tax    = Catazilo\Attribute_Registry::taxonomy( $attribute['slug'] );
							$list_terms  = taxonomy_exists( $list_tax ) ? get_terms(
								array(
									'taxonomy'   => $list_tax,
									'hide_empty' => false,
								)
							) : array();
							$list_terms  = is_array( $list_terms ) ? Catazilo\Filter_Sidebar::sort_terms( $list_terms, 'asc' ) : array();
							$is_current  = $editing && $editing['slug'] === $attribute['slug'];
							$yes_no      = static function ( $on ) {
								return '<span class="catazilo-pill ' . ( $on ? 'is-on' : 'is-off' ) . '">' . ( $on ? esc_html__( 'Yes', 'catazilo' ) : esc_html__( 'No', 'catazilo' ) ) . '</span>';
							};
							?>
							<tr class="<?php echo $is_current ? 'is-current' : ''; ?>">
								<td><strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-attributes&edit=' . rawurlencode( $attribute['slug'] ) ) ); ?>"><?php echo esc_html( $attribute['name'] ); ?></a></strong></td>
								<td><code><?php echo esc_html( $attribute['slug'] ); ?></code></td>
								<td class="catazilo-attr-values-cell">
									<span class="catazilo-attr-values-count"><?php echo esc_html( (string) count( $list_terms ) ); ?></span>
									<?php foreach ( array_slice( $list_terms, 0, 4 ) as $chip ) : ?>
										<span class="catazilo-chip"><?php echo esc_html( $chip->name ); ?></span>
									<?php endforeach; ?>
									<?php if ( count( $list_terms ) > 4 ) : ?>
										<span class="catazilo-chip is-more">+<?php echo esc_html( (string) ( count( $list_terms ) - 4 ) ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo $yes_no( ! empty( $attribute['visible'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper. ?></td>
								<td><?php echo $yes_no( ! empty( $attribute['filterable'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper. ?></td>
								<td class="catazilo-attr-actions">
									<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-attributes&edit=' . rawurlencode( $attribute['slug'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'catazilo' ); ?></a>
									<form method="post" class="catazilo-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this attribute and its values? Products are not deleted.', 'catazilo' ) ); ?>');">
										<?php wp_nonce_field( 'catazilo_save_attribute' ); ?>
										<input type="hidden" name="catazilo_attribute_action" value="delete" />
										<input type="hidden" name="slug" value="<?php echo esc_attr( $attribute['slug'] ); ?>" />
										<button type="submit" class="button-link-delete"><?php esc_html_e( 'Delete', 'catazilo' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No attributes yet.', 'catazilo' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
