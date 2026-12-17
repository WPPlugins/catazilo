<?php
/**
 * Contact details on the product page: phone, email, location and an
 * optional Contact button, all from Settings. A row is printed only when its
 * value is usable, and nothing at all is printed when no row remains.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$contact  = catazilo_get_settings();
$phone    = trim( (string) ( $contact['contact_phone'] ?? '' ) );
$email    = trim( (string) ( $contact['contact_email'] ?? '' ) );
$location = trim( (string) ( $contact['contact_location'] ?? '' ) );
$map      = trim( (string) ( $contact['contact_map_url'] ?? '' ) );
$button   = trim( (string) ( $contact['contact_button_url'] ?? '' ) );

// Valid tel: URI: keep a leading +, digits only, and an extension as ";ext=".
// "+1 (555) 010-0100 ext. 12" becomes "tel:+15550100100;ext=12".
$phone_ext = '';
$phone_num = $phone;
if ( preg_match( '/^(.*?)(?:\s*(?:ext\.?|extension|x|#)\s*)(\d+)\s*$/i', $phone, $phone_parts ) ) {
	$phone_num = $phone_parts[1];
	$phone_ext = $phone_parts[2];
}
$phone_href = preg_replace( '/[^0-9]/', '', $phone_num );
if ( '' !== $phone_href && 0 === strpos( ltrim( $phone_num ), '+' ) ) {
	$phone_href = '+' . $phone_href;
}
if ( '' !== $phone_href && '' !== $phone_ext ) {
	$phone_href .= ';ext=' . $phone_ext;
}

$icon_paths = array(
	'phone'      => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.8 12.8 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
	'phone-call' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.8 12.8 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/><path d="M15 2a7 7 0 0 1 7 7M15 6a3 3 0 0 1 3 3"/>',
	'mail'       => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
	'mail-open'  => '<path d="m22 10-10 7L2 10l10-8 10 8Z"/><path d="M2 10v10h20V10"/>',
	'map-pin'    => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
	'map'        => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3V6Z"/><path d="M9 3v15M15 6v15"/>',
	'navigation' => '<path d="m3 11 19-9-9 19-2-8-8-2Z"/>',
);

// Fixed local icon markup; setting values select an icon but cannot inject HTML.
$icon_html = static function ( $selected ) use ( $icon_paths ) {
	if ( ! isset( $icon_paths[ $selected ] ) ) {
		return '';
	}
	return '<span class="catazilo-contact-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">' . $icon_paths[ $selected ] . '</svg></span>';
};
$arrow_html = '<span class="catazilo-contact-arrow" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M7 17 17 7M8 7h9v9"/></svg></span>';

$rows = array();
if ( '' !== $phone && '' !== $phone_href ) {
	$rows[] = array(
		'type'  => 'phone',
		'icon'  => $contact['contact_phone_icon'] ?? 'phone',
		'label' => __( 'Phone', 'catazilo' ),
		'value' => $phone,
		'href'  => 'tel:' . $phone_href,
		'blank' => false,
	);
}
if ( '' !== $email && is_email( $email ) ) {
	$rows[] = array(
		'type'  => 'email',
		'icon'  => $contact['contact_email_icon'] ?? 'mail',
		'label' => __( 'Email', 'catazilo' ),
		'value' => $email,
		'href'  => 'mailto:' . $email,
		'blank' => false,
	);
}
if ( '' !== $location ) {
	$rows[] = array(
		'type'  => 'location',
		'icon'  => $contact['contact_location_icon'] ?? 'map-pin',
		'label' => __( 'Location', 'catazilo' ),
		'value' => $location,
		'href'  => '' !== $map ? esc_url( $map ) : '',
		'blank' => true,
	);
}
$button = '' !== $button ? esc_url( $button ) : '';

if ( ! $rows && '' === $button ) {
	return;
}
?>
<div class="catazilo-contact-details" role="group" aria-label="<?php esc_attr_e( 'Contact information', 'catazilo' ); ?>">
	<?php if ( $rows ) : ?>
		<ul class="catazilo-contact-list">
			<?php foreach ( $rows as $row ) : ?>
				<li class="catazilo-contact-row catazilo-contact-row--<?php echo esc_attr( $row['type'] ); ?>">
					<?php
					$inner = $icon_html( $row['icon'] )
						. '<span class="catazilo-contact-text"><span class="catazilo-contact-label">' . esc_html( $row['label'] ) . '</span><span class="catazilo-contact-value">' . esc_html( $row['value'] ) . '</span></span>';
					if ( '' !== $row['href'] ) {
						$target = $row['blank'] ? ' target="_blank" rel="noopener noreferrer"' : '';
						$href   = 'location' === $row['type'] ? esc_url( $row['href'] ) : esc_attr( $row['href'] );
						echo '<a class="catazilo-contact-link" href="' . $href . '"' . $target . '>' . $inner . $arrow_html . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped parts.
					} else {
						echo '<span class="catazilo-contact-link is-static">' . $inner . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped parts.
					}
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ( '' !== $button ) : ?>
		<a class="catazilo-contact-button" href="<?php echo esc_url( $button ); ?>"><?php esc_html_e( 'Contact Us', 'catazilo' ); ?></a>
	<?php endif; ?>
</div>
