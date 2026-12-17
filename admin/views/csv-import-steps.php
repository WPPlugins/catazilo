<?php
/**
 * Import / Export screen: export card and the six-step import workflow.
 * Included by import-export.php.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Catazilo\Csv_Tools;

$state  = Csv_Tools::state();
$stages = array( 'upload', 'map', 'preview', 'run', 'done' );
$step   = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$stage  = isset( $state['stage'] ) && in_array( $state['stage'], $stages, true ) ? $state['stage'] : 'upload';
// The stored stage wins; the address only selects an earlier, still valid step.
if ( '' === $step || ! in_array( $step, $stages, true ) || array_search( $step, $stages, true ) > array_search( $stage, $stages, true ) ) {
	$step = $stage;
}
if ( in_array( $stage, array( 'run', 'done' ), true ) ) {
	$step = $stage;
}
$fields      = Csv_Tools::FIELDS;
$guide       = Csv_Tools::field_guide();
$demo_url    = static function ( $variant ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=catazilo_demo_csv&variant=' . $variant ), 'catazilo_demo_csv' );
};
$step_labels = array(
	'upload'  => __( 'Upload', 'catazilo' ),
	'map'     => __( 'Map columns', 'catazilo' ),
	'preview' => __( 'Preview & options', 'catazilo' ),
	'run'     => __( 'Import', 'catazilo' ),
	'done'    => __( 'Summary', 'catazilo' ),
);
$counts = wp_count_posts( catazilo_post_type() );
?>
<section class="catazilo-detect-card" aria-labelledby="catazilo-export-title">
	<h2 id="catazilo-export-title"><?php esc_html_e( 'Export products', 'catazilo' ); ?></h2>
	<p><?php esc_html_e( 'Download a CSV that can be edited in a spreadsheet and imported again without creating duplicates. To export one product or a selection, use the Export CSV link or the "Export selected to CSV" bulk action on All Products.', 'catazilo' ); ?></p>
	<form class="catazilo-inline-form" method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="catazilo_export_products" />
		<?php wp_nonce_field( 'catazilo_export_products', '_wpnonce', false ); ?>
		<label for="catazilo-export-status-page"><?php esc_html_e( 'Products', 'catazilo' ); ?></label>
		<select id="catazilo-export-status-page" name="status">
			<option value="all"><?php esc_html_e( 'All statuses', 'catazilo' ); ?></option>
			<?php foreach ( Csv_Tools::STATUSES as $status_key ) : ?>
				<?php $status_obj = get_post_status_object( $status_key ); ?>
				<option value="<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( sprintf( '%s (%d)', $status_obj ? $status_obj->label : $status_key, (int) ( $counts->$status_key ?? 0 ) ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Export Products', 'catazilo' ); ?></button>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=catazilo_export_template' ), 'catazilo_export_template' ) ); ?>"><?php esc_html_e( 'Empty template', 'catazilo' ); ?></a>
	</form>
</section>

<section class="catazilo-detect-card catazilo-import" id="catazilo-import" aria-labelledby="catazilo-import-title">
	<div class="catazilo-import-head">
		<h2 id="catazilo-import-title"><?php esc_html_e( 'Import products', 'catazilo' ); ?></h2>
		<p class="catazilo-import-downloads">
			<a class="button" href="<?php echo esc_url( $demo_url( 'demo' ) ); ?>"><?php esc_html_e( 'Download Demo CSV', 'catazilo' ); ?></a>
			<a class="button" href="<?php echo esc_url( $demo_url( 'guide' ) ); ?>"><?php esc_html_e( 'Field guide', 'catazilo' ); ?></a>
		</p>
		<p class="description"><?php esc_html_e( 'The demo CSV has one header row and two example products. Only "title" is required; every other column is optional and can be left empty. Replace the example rows with your products and import the file.', 'catazilo' ); ?></p>
	</div>

	<ol class="catazilo-steps" aria-label="<?php esc_attr_e( 'Import progress', 'catazilo' ); ?>">
		<?php
		$current_index = array_search( $step, $stages, true );
		foreach ( $step_labels as $key => $label ) :
			$index = array_search( $key, $stages, true );
			$class = $index < $current_index ? 'is-done' : ( $index === $current_index ? 'is-current' : '' );
			?>
			<li class="<?php echo esc_attr( $class ); ?>"<?php echo $index === $current_index ? ' aria-current="step"' : ''; ?>><span class="catazilo-step-num"><?php echo esc_html( (string) ( $index + 1 ) ); ?></span> <?php echo esc_html( $label ); ?></li>
		<?php endforeach; ?>
	</ol>

	<?php if ( 'upload' === $step ) : ?>
		<form method="post" enctype="multipart/form-data" class="catazilo-upload">
			<?php wp_nonce_field( 'catazilo_import_upload' ); ?>
			<input type="hidden" name="catazilo_import_action" value="upload" />
			<label for="catazilo-csv"><strong><?php esc_html_e( 'CSV file', 'catazilo' ); ?></strong></label>
			<input type="file" id="catazilo-csv" name="catazilo_csv" accept=".csv,text/csv" required />
			<p class="description"><?php esc_html_e( 'UTF-8 CSV, up to 8 MB and 20,000 rows. Comma, semicolon and tab separated files are detected automatically. Nothing is changed until you confirm the preview.', 'catazilo' ); ?></p>
			<?php submit_button( __( 'Upload and continue', 'catazilo' ), 'primary', 'submit', false ); ?>
		</form>
		<details class="catazilo-guide">
			<summary><?php esc_html_e( 'Column reference and matching rules', 'catazilo' ); ?></summary>
			<p><?php esc_html_e( 'Existing products are matched in this order: Product ID (only when its slug, title or SKU also matches), slug, SKU, then title plus identical attributes for rows without a SKU. Ambiguous matches are never overwritten; the row is reported instead. Blank cells keep existing values unless you choose otherwise on the preview step.', 'catazilo' ); ?></p>
			<div class="catazilo-table-wrap">
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Column', 'catazilo' ); ?></th><th><?php esc_html_e( 'Type', 'catazilo' ); ?></th><th><?php esc_html_e( 'Required', 'catazilo' ); ?></th><th><?php esc_html_e( 'Format', 'catazilo' ); ?></th><th><?php esc_html_e( 'Example', 'catazilo' ); ?></th><th><?php esc_html_e( 'Notes', 'catazilo' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $guide as $key => $doc ) : ?>
							<tr>
								<td><code><?php echo esc_html( $key ); ?></code><?php echo in_array( $key, Csv_Tools::TEMPLATE_COLUMNS, true ) ? '' : ' <span class="description">' . esc_html__( '(export / advanced)', 'catazilo' ) . '</span>'; ?></td>
								<td><?php echo esc_html( $doc['type'] ); ?></td>
								<td><?php echo esc_html( $doc['required'] ); ?></td>
								<td><?php echo esc_html( $doc['format'] ); ?></td>
								<td><code><?php echo esc_html( $doc['example'] ); ?></code></td>
								<td><?php echo esc_html( $doc['notes'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</details>

	<?php elseif ( 'map' === $step && ! empty( $state['headers'] ) ) : ?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: file name, 2: number of rows. */
					_n( '%1$s — %2$d product row found. Columns were matched automatically; check them below.', '%1$s — %2$d product rows found. Columns were matched automatically; check them below.', (int) $state['rows'], 'catazilo' ),
					$state['name'] ?? '',
					(int) $state['rows']
				)
			);
			?>
		</p>
		<form method="post">
			<?php wp_nonce_field( 'catazilo_import_map' ); ?>
			<input type="hidden" name="catazilo_import_action" value="map" />
			<table class="widefat striped catazilo-map-table">
				<thead><tr><th><?php esc_html_e( 'Catazilo field', 'catazilo' ); ?></th><th><?php esc_html_e( 'CSV column', 'catazilo' ); ?></th><th><?php esc_html_e( 'Format', 'catazilo' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $fields as $field => $label ) : ?>
						<?php
						$mapped = $state['map'][ $field ] ?? null;
						?>
						<tr>
							<th scope="row"><label for="catazilo-map-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label> <code><?php echo esc_html( $field ); ?></code></th>
							<td>
								<select id="catazilo-map-<?php echo esc_attr( $field ); ?>" name="catazilo_map[<?php echo esc_attr( $field ); ?>]">
									<option value=""><?php esc_html_e( 'Do not import', 'catazilo' ); ?></option>
									<?php foreach ( $state['headers'] as $index => $header ) : ?>
										<option value="<?php echo esc_attr( (string) $index ); ?>" <?php selected( null !== $mapped && (int) $mapped === (int) $index ); ?>><?php echo esc_html( '' !== $header ? $header : sprintf( /* translators: %d: column number. */ __( 'Column %d', 'catazilo' ), $index + 1 ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td class="description"><?php echo esc_html( $guide[ $field ]['format'] ?? '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="catazilo-actions-row">
				<?php submit_button( __( 'Continue to preview', 'catazilo' ), 'primary', 'submit', false ); ?>
			</p>
		</form>

	<?php elseif ( 'preview' === $step && ! empty( $state['map'] ) ) : ?>
		<?php
		$issues     = (array) ( $state['issues'] ?? array() );
		$error_rows = (int) ( $state['error_rows'] ?? 0 );
		$warn_count = count(
			array_filter(
				$issues,
				static function ( $issue ) {
					return 'warning' === $issue[1];
				}
			)
		);
		$shown_fields = array_keys( $state['map'] );
		?>
		<div class="catazilo-preview-stats">
			<span><strong><?php echo esc_html( number_format_i18n( (int) $state['rows'] ) ); ?></strong> <?php esc_html_e( 'rows', 'catazilo' ); ?></span>
			<span class="<?php echo $error_rows ? 'is-bad' : 'is-ok'; ?>"><strong><?php echo esc_html( number_format_i18n( $error_rows ) ); ?></strong> <?php esc_html_e( 'rows with errors (will be skipped)', 'catazilo' ); ?></span>
			<span class="<?php echo $warn_count ? 'is-warn' : 'is-ok'; ?>"><strong><?php echo esc_html( number_format_i18n( $warn_count ) ); ?></strong> <?php esc_html_e( 'warnings', 'catazilo' ); ?></span>
		</div>

		<h3><?php esc_html_e( 'Sample (first 10 rows)', 'catazilo' ); ?></h3>
		<div class="catazilo-table-wrap">
			<table class="widefat striped catazilo-preview-table">
				<thead><tr><th><?php esc_html_e( 'Line', 'catazilo' ); ?></th><?php foreach ( $shown_fields as $field ) : ?><th><?php echo esc_html( $fields[ $field ] ?? $field ); ?></th><?php endforeach; ?></tr></thead>
				<tbody>
					<?php foreach ( (array) ( $state['preview'] ?? array() ) as $row ) : ?>
						<tr class="<?php echo $row['errors'] ? 'has-error' : ''; ?>">
							<td><?php echo esc_html( (string) $row['line'] ); ?></td>
							<?php foreach ( $shown_fields as $field ) : ?>
								<td><?php echo esc_html( (string) ( $row['data'][ $field ] ?? '' ) ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $issues ) : ?>
			<h3><?php esc_html_e( 'Detected problems', 'catazilo' ); ?></h3>
			<ul class="catazilo-issues">
				<?php foreach ( array_slice( $issues, 0, 200 ) as $issue ) : ?>
					<li class="is-<?php echo esc_attr( $issue[1] ); ?>"><strong><?php echo esc_html( sprintf( /* translators: %d: line number. */ __( 'Line %d', 'catazilo' ), (int) $issue[0] ) ); ?>:</strong> <?php echo esc_html( $issue[2] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( count( $issues ) > 200 ) : ?>
				<p class="description"><?php esc_html_e( 'Only the first 200 problems are listed. All of them are included in the report after the import.', 'catazilo' ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="catazilo-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'No problems found.', 'catazilo' ); ?></p>
		<?php endif; ?>

		<form method="post" class="catazilo-import-options">
			<?php wp_nonce_field( 'catazilo_import_start' ); ?>
			<input type="hidden" name="catazilo_import_action" value="start" />
			<h3><?php esc_html_e( 'Import options', 'catazilo' ); ?></h3>
			<fieldset>
				<legend><?php esc_html_e( 'Products', 'catazilo' ); ?></legend>
				<label><input type="radio" name="catazilo_mode" value="create_update" checked /> <?php esc_html_e( 'Create new products and update existing ones', 'catazilo' ); ?></label>
				<label><input type="radio" name="catazilo_mode" value="create_only" /> <?php esc_html_e( 'Create new products only (skip existing)', 'catazilo' ); ?></label>
				<label><input type="radio" name="catazilo_mode" value="update_only" /> <?php esc_html_e( 'Update existing products only (skip new)', 'catazilo' ); ?></label>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Rows', 'catazilo' ); ?></legend>
				<label><input type="radio" name="catazilo_rows" value="all" checked /> <?php esc_html_e( 'All rows', 'catazilo' ); ?></label>
				<label class="catazilo-range"><input type="radio" name="catazilo_rows" value="range" /> <?php esc_html_e( 'Only lines', 'catazilo' ); ?>
					<input type="number" name="catazilo_from" min="2" max="<?php echo esc_attr( (string) ( $state['last_line'] ?? 2 ) ); ?>" value="2" aria-label="<?php esc_attr_e( 'First line', 'catazilo' ); ?>" />
					<?php esc_html_e( 'to', 'catazilo' ); ?>
					<input type="number" name="catazilo_to" min="2" max="<?php echo esc_attr( (string) ( $state['last_line'] ?? 2 ) ); ?>" value="<?php echo esc_attr( (string) ( $state['last_line'] ?? 2 ) ); ?>" aria-label="<?php esc_attr_e( 'Last line', 'catazilo' ); ?>" />
				</label>
				<p class="description"><?php esc_html_e( 'Line numbers as shown above; line 1 is the header.', 'catazilo' ); ?></p>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Blank cells', 'catazilo' ); ?></legend>
				<label><input type="checkbox" name="catazilo_blank_clears" value="1" /> <?php esc_html_e( 'Blank cells remove existing values (descriptions, SKU, categories, brands, tags, featured image and gallery)', 'catazilo' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off (recommended): blank cells keep what the product already has. Media files are never deleted from the Media Library.', 'catazilo' ); ?></p>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Images', 'catazilo' ); ?></legend>
				<label><input type="checkbox" name="catazilo_ignore_ids" value="1" /> <?php esc_html_e( 'This file was exported from another site: ignore numeric attachment IDs', 'catazilo' ); ?></label>
				<p class="description"><?php esc_html_e( 'Attachment IDs differ between sites and could point to unrelated images here. With this option, images are matched only by file name, uploads path or web address.', 'catazilo' ); ?></p>
				<label><input type="checkbox" name="catazilo_download_images" value="1" /> <?php esc_html_e( 'Download images given as web addresses (https://…) that are not in the Media Library yet', 'catazilo' ); ?></label>
				<p class="description"><?php esc_html_e( 'Each address is downloaded once and added to the Media Library; importing the file again reuses it. An image with the same file name already in the Media Library is reused instead.', 'catazilo' ); ?></p>
				<label for="catazilo-source-site"><?php esc_html_e( 'Original site address (optional)', 'catazilo' ); ?></label>
				<input type="url" class="regular-text" id="catazilo-source-site" name="catazilo_source_site" placeholder="https://example.com" />
				<p class="description"><?php esc_html_e( 'For a file whose image columns contain attachment IDs from another WordPress site: each ID is looked up in that site\'s public Media Library (REST API) and the image is downloaded once. The original site must still be online and its media must be public.', 'catazilo' ); ?></p>
			</fieldset>
			<p class="catazilo-actions-row">
				<?php submit_button( __( 'Start import', 'catazilo' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-import-export&step=map#catazilo-import' ) ); ?>"><?php esc_html_e( 'Back to mapping', 'catazilo' ); ?></a>
			</p>
		</form>

	<?php elseif ( 'run' === $step ) : ?>
		<?php $total = (int) ( $state['total'] ?? 0 ); ?>
		<div id="catazilo-import-run" class="catazilo-import-run" data-total="<?php echo esc_attr( (string) $total ); ?>" data-summary-url="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-import-export&step=done#catazilo-import' ) ); ?>">
			<label for="catazilo-import-progress"><strong><?php esc_html_e( 'Importing…', 'catazilo' ); ?></strong> <span data-import-progress><?php echo esc_html( (int) ( $state['processed'] ?? 0 ) . ' / ' . $total ); ?></span></label>
			<progress id="catazilo-import-progress" max="100" value="<?php echo esc_attr( (string) ( $total ? min( 100, round( (int) ( $state['processed'] ?? 0 ) / $total * 100 ) ) : 0 ) ); ?>" data-import-bar></progress>
			<p class="catazilo-run-counts" role="status" aria-live="polite">
				<?php esc_html_e( 'Created', 'catazilo' ); ?> <strong data-import-count="created"><?php echo esc_html( (string) (int) ( $state['created'] ?? 0 ) ); ?></strong> ·
				<?php esc_html_e( 'Updated', 'catazilo' ); ?> <strong data-import-count="updated"><?php echo esc_html( (string) (int) ( $state['updated'] ?? 0 ) ); ?></strong> ·
				<?php esc_html_e( 'Skipped', 'catazilo' ); ?> <strong data-import-count="skipped"><?php echo esc_html( (string) (int) ( $state['skipped'] ?? 0 ) ); ?></strong> ·
				<?php esc_html_e( 'Failed', 'catazilo' ); ?> <strong data-import-count="failed"><?php echo esc_html( (string) (int) ( $state['failed'] ?? 0 ) ); ?></strong>
			</p>
			<p class="notice notice-warning inline" hidden data-import-paused><?php esc_html_e( 'The connection was interrupted. Continue with the button below; finished rows are not imported twice.', 'catazilo' ); ?></p>
			<form method="post" data-import-fallback>
				<?php wp_nonce_field( 'catazilo_import_batch' ); ?>
				<input type="hidden" name="catazilo_import_action" value="batch" />
				<?php submit_button( __( 'Import next rows', 'catazilo' ), 'primary', 'submit', false ); ?>
			</form>
			<p class="description"><?php esc_html_e( 'Keep this page open. Rows are imported 20 at a time.', 'catazilo' ); ?></p>
		</div>

	<?php elseif ( 'done' === $step ) : ?>
		<?php $log = (array) ( $state['log'] ?? array() ); ?>
		<div class="catazilo-summary-grid">
			<div class="is-created"><strong><?php echo esc_html( number_format_i18n( (int) ( $state['created'] ?? 0 ) ) ); ?></strong><span><?php esc_html_e( 'Created', 'catazilo' ); ?></span></div>
			<div class="is-updated"><strong><?php echo esc_html( number_format_i18n( (int) ( $state['updated'] ?? 0 ) ) ); ?></strong><span><?php esc_html_e( 'Updated', 'catazilo' ); ?></span></div>
			<div class="is-skipped"><strong><?php echo esc_html( number_format_i18n( (int) ( $state['skipped'] ?? 0 ) ) ); ?></strong><span><?php esc_html_e( 'Skipped', 'catazilo' ); ?></span></div>
			<div class="is-failed"><strong><?php echo esc_html( number_format_i18n( (int) ( $state['failed'] ?? 0 ) ) ); ?></strong><span><?php esc_html_e( 'Failed', 'catazilo' ); ?></span></div>
		</div>
		<?php if ( $log ) : ?>
			<h3><?php esc_html_e( 'Rows that need attention', 'catazilo' ); ?></h3>
			<div class="catazilo-table-wrap">
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Line', 'catazilo' ); ?></th><th><?php esc_html_e( 'Product', 'catazilo' ); ?></th><th><?php esc_html_e( 'Result', 'catazilo' ); ?></th><th><?php esc_html_e( 'Details', 'catazilo' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( array_slice( $log, 0, 300 ) as $entry ) : ?>
							<tr class="is-<?php echo esc_attr( (string) $entry[2] ); ?>"><td><?php echo esc_html( (string) $entry[0] ); ?></td><td><?php echo esc_html( (string) $entry[1] ); ?></td><td><?php echo esc_html( ucfirst( (string) $entry[2] ) ); ?></td><td><?php echo esc_html( (string) $entry[3] ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<p class="catazilo-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Every row was imported without problems.', 'catazilo' ); ?></p>
		<?php endif; ?>
		<p class="catazilo-actions-row">
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . catazilo_post_type() ) ); ?>"><?php esc_html_e( 'View products', 'catazilo' ); ?></a>
			<?php if ( $log ) : ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=catazilo_import_errors' ), 'catazilo_import_errors' ) ); ?>"><?php esc_html_e( 'Download report (CSV)', 'catazilo' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( 'upload' !== $step ) : ?>
		<form method="post" class="catazilo-start-over">
			<?php wp_nonce_field( 'catazilo_import_reset' ); ?>
			<input type="hidden" name="catazilo_import_action" value="reset" />
			<button type="submit" class="button-link"><?php echo 'done' === $step ? esc_html__( 'Import another file', 'catazilo' ) : esc_html__( 'Cancel and start over', 'catazilo' ); ?></button>
		</form>
	<?php endif; ?>
</section>
