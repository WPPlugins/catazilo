<?php
/**
 * Product specifications table.
 *
 * @package Catazilo
 *
 * @var array<string, mixed> $args Template arguments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : get_the_ID();
$raw_rows   = Catazilo\Product_Presenter::specification_rows( $product_id );
$heading    = ! isset( $args['show_heading'] ) || ! empty( $args['show_heading'] );

$rows = array();
foreach ( (array) $raw_rows as $row ) {
	$spec_label = trim( (string) ( $row['label'] ?? '' ) );
	$spec_value = trim( (string) ( $row['value'] ?? '' ) );
	if ( '' === $spec_label || '' === $spec_value ) {
		continue;
	}
	$rows[] = array(
		'label' => $spec_label,
		'value' => $spec_value,
	);
}

if ( ! $rows ) {
	return;
}
?>
<section class="catazilo-specifications">
	<?php if ( $heading ) : ?>
		<h2 class="catazilo-panel-title"><?php esc_html_e( 'Specifications', 'catazilo' ); ?></h2>
	<?php endif; ?>
	<table class="catazilo-specs">
		<caption class="catazilo-sr-only"><?php esc_html_e( 'Product specifications', 'catazilo' ); ?></caption>
		<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
					<td><?php echo esc_html( $row['value'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</section>
