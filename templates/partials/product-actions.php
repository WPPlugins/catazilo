<?php
/**
 * Quote and availability buttons. Links come from the plugin settings.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings    = catazilo_get_settings();
$quote       = esc_url( (string) $settings['quote_url'] );
$available   = esc_url( (string) $settings['availability_url'] );

if ( '' === $quote && '' === $available ) {
	return;
}
?>
<div class="catazilo-product-actions">
	<?php if ( '' !== $quote ) : ?>
		<a class="catazilo-btn catazilo-btn-quote" href="<?php echo esc_url( $quote ); ?>"><?php echo esc_html( $settings['quote_label'] ); ?></a>
	<?php endif; ?>
	<?php if ( '' !== $available ) : ?>
		<a class="catazilo-btn catazilo-btn-availability" href="<?php echo esc_url( $available ); ?>"><?php echo esc_html( $settings['availability_label'] ); ?></a>
	<?php endif; ?>
</div>
