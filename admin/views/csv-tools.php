<?php
/**
 * Import and export view.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap catazilo-admin catazilo-tools">
	<div class="catazilo-settings-heading">
		<div class="catazilo-heading-copy">
			<p class="catazilo-settings-eyebrow"><?php esc_html_e( 'Catazilo / Tools', 'catazilo' ); ?></p>
			<h1><?php esc_html_e( 'Import / Export', 'catazilo' ); ?></h1>
			<p class="catazilo-settings-intro"><?php esc_html_e( 'Move catalog data with CSV and review possible duplicates. Imports never include prices, stock or payments.', 'catazilo' ); ?></p>
		</div>
		<div class="catazilo-heading-actions"><span class="catazilo-settings-version">v<?php echo esc_html( CATAZILO_VERSION ); ?></span></div>
	</div>

	<?php include CATAZILO_PATH . 'admin/views/csv-import-steps.php'; ?>

	<section class="catazilo-detect-card" aria-labelledby="catazilo-demo-title">
		<h2 id="catazilo-demo-title"><?php esc_html_e( 'Demo Products for Layout Testing', 'catazilo' ); ?></h2>
		<p><?php esc_html_e( 'Add six optional example products with illustrative images, a category, a brand and a color attribute. Nothing is added during plugin activation. Images are mockups, not supplier photography.', 'catazilo' ); ?></p>
		<?php if ( isset( $_GET['cz_demo'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-info inline"><p><?php echo esc_html( Catazilo\Sample_Products::notice_text( sanitize_key( wp_unslash( $_GET['cz_demo'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="catazilo_create_demo_products" />
			<?php wp_nonce_field( 'catazilo_create_demo_products' ); ?>
			<p><label><input type="checkbox" name="publish_demo" value="1" /> <?php esc_html_e( 'Publish demo products immediately (visible to visitors). Leave unchecked to create drafts.', 'catazilo' ); ?></label></p>
			<?php submit_button( __( 'Add Demo Products (6)', 'catazilo' ), 'secondary', 'submit', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Safe to click again: previously imported demo products are skipped; original products are not overwritten. Delete examples individually from Products → All Products when finished.', 'catazilo' ); ?></p>
	</section>
	<section class="catazilo-detect-card" id="catazilo-duplicates" aria-labelledby="catazilo-duplicates-title">
		<h2 id="catazilo-duplicates-title"><?php esc_html_e( 'Review Possible Duplicate Products', 'catazilo' ); ?></h2>
		<p><?php esc_html_e( 'Lists catalog records that share a SKU or have the same name and identical specifications without a SKU. Same-name products with different specifications are not listed. Nothing is deleted automatically.', 'catazilo' ); ?></p>
		<?php
		$dup_message = isset( $_GET['cz_dup'] ) ? sanitize_key( wp_unslash( $_GET['cz_dup'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$dup_notices = array(
			'drafted'   => __( 'The product was moved to Draft. It is hidden from visitors and can be published again from All Products at any time.', 'catazilo' ),
			'dismissed' => __( 'Marked as not duplicates. The group will be listed again only if another matching product appears.', 'catazilo' ),
			'reset'     => __( 'All dismissed groups are shown again.', 'catazilo' ),
		);
		if ( isset( $dup_notices[ $dup_message ] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( $dup_notices[ $dup_message ] ) . '</p></div>';
		}
		$duplicate_groups = Catazilo\Duplicate_Detector::review_groups();
		?>
		<?php if ( ! $duplicate_groups ) : ?>
			<p class="catazilo-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'No possible duplicates found.', 'catazilo' ); ?></p>
		<?php else : ?>
			<p><strong><?php echo esc_html( sprintf( /* translators: %d: number of groups. */ _n( '%d group to review', '%d groups to review', count( $duplicate_groups ), 'catazilo' ), count( $duplicate_groups ) ) ); ?></strong></p>
			<?php foreach ( $duplicate_groups as $match_key => $items ) : ?>
				<?php $group_hash = Catazilo\Duplicate_Detector::group_hash( $match_key, $items ); ?>
				<div class="catazilo-dup-group">
					<div class="catazilo-dup-head">
						<strong><?php echo esc_html( Catazilo\Duplicate_Detector::group_label( $match_key ) ); ?></strong>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="catazilo_duplicate_action" />
								<input type="hidden" name="do" value="dismiss" />
								<input type="hidden" name="group" value="<?php echo esc_attr( $group_hash ); ?>" />
								<?php wp_nonce_field( 'catazilo_duplicate_action' ); ?>
								<button type="submit" class="button button-small"><?php esc_html_e( 'Not duplicates', 'catazilo' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
					<table class="widefat catazilo-dup-table">
						<thead><tr>
							<th class="catazilo-dup-img"><span class="screen-reader-text"><?php esc_html_e( 'Image', 'catazilo' ); ?></span></th>
							<th><?php esc_html_e( 'Product', 'catazilo' ); ?></th>
							<th><?php esc_html_e( 'SKU', 'catazilo' ); ?></th>
							<th><?php esc_html_e( 'Status', 'catazilo' ); ?></th>
							<th><?php esc_html_e( 'Modified', 'catazilo' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'catazilo' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $items as $item ) : ?>
							<tr>
								<td class="catazilo-dup-img"><?php echo get_the_post_thumbnail( $item['id'], array( 44, 44 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td><a href="<?php echo esc_url( (string) get_edit_post_link( $item['id'] ) ); ?>"><?php echo esc_html( $item['title'] ); ?></a> <span class="catazilo-muted">#<?php echo esc_html( (string) $item['id'] ); ?></span></td>
								<td><?php echo esc_html( '' !== $item['sku'] ? $item['sku'] : '—' ); ?></td>
								<td><?php echo esc_html( (string) get_post_status_object( $item['status'] )->label ); ?></td>
								<td><?php echo esc_html( (string) get_the_modified_date( '', $item['id'] ) ); ?></td>
								<td class="catazilo-dup-actions">
									<a href="<?php echo esc_url( (string) get_permalink( $item['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'catazilo' ); ?></a>
									<?php if ( 'draft' !== $item['status'] && current_user_can( 'edit_post', $item['id'] ) ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="catazilo_duplicate_action" />
											<input type="hidden" name="do" value="draft" />
											<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $item['id'] ); ?>" />
											<?php wp_nonce_field( 'catazilo_duplicate_action' ); ?>
											<button type="submit" class="button-link"><?php esc_html_e( 'Move to Draft', 'catazilo' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
		<?php if ( get_option( Catazilo\Duplicate_Detector::DISMISSED_OPTION ) && current_user_can( 'manage_options' ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="catazilo-dup-reset">
				<input type="hidden" name="action" value="catazilo_duplicate_action" />
				<input type="hidden" name="do" value="reset" />
				<?php wp_nonce_field( 'catazilo_duplicate_action' ); ?>
				<button type="submit" class="button-link"><?php esc_html_e( 'Show dismissed groups again', 'catazilo' ); ?></button>
			</form>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Move to Draft hides a copy from visitors without deleting it, its images or its links. Draft products remain listed here until they are deleted or published under a different SKU/name.', 'catazilo' ); ?></p>
	</section>

</div>
