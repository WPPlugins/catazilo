<?php
/**
 * Settings screen.
 *
 * Every setting is stored in the catazilo_settings option. The active tab is
 * resolved on the server from ?tab= and rendered in the first paint; the
 * form is saved with AJAX (Options_Store::ajax_save) and falls back to
 * options.php without JavaScript.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Catazilo\Admin_Screens;
use Catazilo\Options_Store;

$settings   = catazilo_get_settings();
$defaults   = catazilo_default_settings();
$sorts      = catazilo_sort_options();
$tabs       = Options_Store::tabs();
$active_tab = Options_Store::current_tab();
$tab_icons  = array(
	'dashboard'   => 'home',
	'general'     => 'settings',
	'catalog'     => 'grid',
	'single'      => 'file',
	'categories'  => 'folder',
	'images'      => 'image',
	'site-colors' => 'palette',
	'shortcodes'  => 'list',
	'advanced'    => 'sliders',
);
$tab_intros = array(
	'dashboard'   => __( 'Catalog overview, recent activity and shortcuts.', 'catazilo' ),
	'general'     => __( 'Catalog addresses, archive title and shortcode reference.', 'catazilo' ),
	'catalog'     => __( 'Shop and collection page layout, filters, grid and product cards.', 'catazilo' ),
	'single'      => __( 'Product page layout, quote buttons, contact details and sections.', 'catazilo' ),
	'categories'  => __( 'Category and brand labels, and what collection pages show.', 'catazilo' ),
	'images'      => __( 'Image proportions, gallery thumbnails and the placeholder image.', 'catazilo' ),
	'site-colors' => __( 'Accent color used by buttons, links and active states.', 'catazilo' ),
	'shortcodes'  => __( 'Build a [catazilo] shortcode for any page, with a fixed product scope and optional filters.', 'catazilo' ),
	'advanced'    => __( 'Asset loading, debugging, defaults and uninstall behavior.', 'catazilo' ),
);

/*
 * ---------------------------------------------------------------------------
 * Field helpers. All output is escaped here; callers pass plain text.
 * ---------------------------------------------------------------------------
 */
$field_name = static function ( $key ) {
	return 'catazilo_settings[' . $key . ']';
};

$field_open = static function ( $label, $for = '', $help = '', $attrs = array() ) {
	$attr_html = '';
	foreach ( $attrs as $name => $value ) {
		$attr_html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
	}
	echo '<div class="catazilo-admin-field" data-catazilo-admin-field' . $attr_html . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	echo '<div class="catazilo-admin-field-label">';
	if ( $for ) {
		echo '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
	} else {
		echo '<span class="catazilo-admin-label-text">' . esc_html( $label ) . '</span>';
	}
	if ( '' !== $help ) {
		echo '<p class="catazilo-admin-help">' . esc_html( $help ) . '</p>';
	}
	echo '</div><div class="catazilo-admin-field-control">';
};

$field_close = static function () {
	echo '</div></div>';
};

$card_open = static function ( $title, $desc = '', $id = '' ) {
	echo '<section class="catazilo-admin-card"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
	echo '<header class="catazilo-admin-card-head"><div><h2 class="catazilo-admin-card-title">' . esc_html( $title ) . '</h2>';
	if ( '' !== $desc ) {
		echo '<p class="catazilo-admin-card-desc">' . esc_html( $desc ) . '</p>';
	}
	echo '</div></header><div class="catazilo-admin-card-body">';
};

$card_close = static function () {
	echo '</div></section>';
};

$switch = static function ( $key, $label, $desc = '' ) use ( $settings, $field_name ) {
	$id = 'catazilo-admin-' . str_replace( '_', '-', $key );
	echo '<div class="catazilo-admin-switch-row" data-catazilo-admin-field>';
	echo '<input type="hidden" name="' . esc_attr( $field_name( $key ) ) . '" value="0" />';
	echo '<input type="checkbox" class="catazilo-admin-switch-input" role="switch" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field_name( $key ) ) . '" value="1" ' . checked( ! empty( $settings[ $key ] ), true, false ) . ( $desc ? ' aria-describedby="' . esc_attr( $id ) . '-desc"' : '' ) . ' />';
	echo '<label class="catazilo-admin-switch" for="' . esc_attr( $id ) . '"><span class="catazilo-admin-switch-track" aria-hidden="true"><span class="catazilo-admin-switch-thumb"></span></span><span class="catazilo-admin-switch-text"><span class="catazilo-admin-switch-label">' . esc_html( $label ) . '</span>';
	if ( $desc ) {
		echo '<span class="catazilo-admin-switch-desc" id="' . esc_attr( $id ) . '-desc">' . esc_html( $desc ) . '</span>';
	}
	echo '</span></label></div>';
};

$input = static function ( $key, $args = array() ) use ( $settings, $field_name ) {
	$args  = wp_parse_args(
		$args,
		array(
			'type'        => 'text',
			'id'          => 'catazilo-admin-' . str_replace( '_', '-', $key ),
			'placeholder' => '',
			'unit'        => '',
			'min'         => null,
			'max'         => null,
			'size'        => 'md',
			'maxlength'   => 0,
			'pattern'     => '',
			'describedby' => '',
			'value'       => $settings[ $key ] ?? '',
			'attrs'       => array(),
		)
	);
	$extra = '';
	foreach ( array( 'min', 'max' ) as $attr ) {
		if ( null !== $args[ $attr ] ) {
			$extra .= ' ' . $attr . '="' . esc_attr( (string) $args[ $attr ] ) . '"';
		}
	}
	if ( $args['maxlength'] ) {
		$extra .= ' maxlength="' . esc_attr( (string) $args['maxlength'] ) . '"';
	}
	if ( $args['pattern'] ) {
		$extra .= ' pattern="' . esc_attr( $args['pattern'] ) . '"';
	}
	if ( $args['describedby'] ) {
		$extra .= ' aria-describedby="' . esc_attr( $args['describedby'] ) . '"';
	}
	foreach ( $args['attrs'] as $name => $value ) {
		$extra .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
	}
	if ( $args['unit'] ) {
		echo '<span class="catazilo-admin-input-group catazilo-admin-size-' . esc_attr( $args['size'] ) . '">';
	}
	echo '<input class="catazilo-admin-input' . ( $args['unit'] ? '' : ' catazilo-admin-size-' . esc_attr( $args['size'] ) ) . '" type="' . esc_attr( $args['type'] ) . '" id="' . esc_attr( $args['id'] ) . '" name="' . esc_attr( $field_name( $key ) ) . '" value="' . esc_attr( (string) $args['value'] ) . '"' . ( $args['placeholder'] ? ' placeholder="' . esc_attr( $args['placeholder'] ) . '"' : '' ) . $extra . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is escaped above.
	if ( $args['unit'] ) {
		echo '<span class="catazilo-admin-input-unit" aria-hidden="true">' . esc_html( $args['unit'] ) . '</span></span>';
	}
	echo '<p class="catazilo-admin-error" hidden></p>';
};

$select = static function ( $key, $choices, $id = '' ) use ( $settings, $field_name ) {
	$id = $id ? $id : 'catazilo-admin-' . str_replace( '_', '-', $key );
	echo '<span class="catazilo-admin-select-wrap"><select class="catazilo-admin-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field_name( $key ) ) . '">';
	foreach ( $choices as $value => $label ) {
		echo '<option value="' . esc_attr( (string) $value ) . '" ' . selected( (string) ( $settings[ $key ] ?? '' ), (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></span>';
};

$segmented = static function ( $key, $choices, $label ) use ( $settings, $field_name ) {
	$current = (string) ( $settings[ $key ] ?? '' );
	echo '<div class="catazilo-admin-segmented" role="radiogroup" aria-label="' . esc_attr( $label ) . '">';
	foreach ( $choices as $value => $choice ) {
		$id = 'catazilo-admin-' . str_replace( '_', '-', $key ) . '-' . sanitize_html_class( (string) $value );
		echo '<input type="radio" class="catazilo-admin-segmented-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field_name( $key ) ) . '" value="' . esc_attr( (string) $value ) . '" ' . checked( $current, (string) $value, false ) . ' />';
		echo '<label class="catazilo-admin-segmented-option" for="' . esc_attr( $id ) . '">' . esc_html( $choice ) . '</label>';
	}
	echo '</div>';
};

/**
 * Color control: native picker + editable HEX + reset to default.
 *
 * @param string $key         Setting key.
 * @param string $label       Visible label.
 * @param bool   $allow_empty Whether empty means "Auto" (follow the accent).
 */
$color = static function ( $key, $label, $allow_empty = false ) use ( $settings, $defaults, $field_name ) {
	$id      = 'catazilo-admin-' . str_replace( '_', '-', $key );
	$stored  = (string) ( $settings[ $key ] ?? '' );
	$default = (string) ( $defaults[ $key ] ?? '' );
	if ( $allow_empty ) {
		$value = catazilo_is_explicit_color( $key, $stored ) ? strtoupper( $stored ) : '';
	} else {
		$value = sanitize_hex_color( $stored ) ? strtoupper( $stored ) : strtoupper( $default );
	}
	$picker = $value ? $value : ( sanitize_hex_color( $default ) ? strtoupper( $default ) : '#2563EB' );
	echo '<div class="catazilo-admin-color" data-catazilo-color-pair>';
	echo '<label class="catazilo-admin-color-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	echo '<div class="catazilo-admin-color-row">';
	echo '<span class="catazilo-admin-color-swatch' . ( '' === $value ? ' is-auto' : '' ) . '"><input type="color" class="catazilo-color-picker" value="' . esc_attr( $picker ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: color setting name. */ __( '%s color picker', 'catazilo' ), $label ) ) . '" /></span>';
	echo '<input id="' . esc_attr( $id ) . '" type="text" class="catazilo-admin-input catazilo-color-hex" name="' . esc_attr( $field_name( $key ) ) . '" value="' . esc_attr( $value ) . '" maxlength="7" spellcheck="false" autocomplete="off" pattern="#[0-9a-fA-F]{6}" ' . ( $allow_empty ? 'data-allow-empty placeholder="' . esc_attr__( 'Auto', 'catazilo' ) . '"' : '' ) . ' />';
	echo '<button type="button" class="catazilo-admin-icon-btn" data-catazilo-admin-color-reset="' . esc_attr( $allow_empty ? '' : strtoupper( $default ) ) . '" title="' . esc_attr( $allow_empty ? __( 'Reset to Auto', 'catazilo' ) : __( 'Reset to default', 'catazilo' ) ) . '"><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: color setting name. */ __( 'Reset %s', 'catazilo' ), $label ) ) . '</span>';
	Admin_Screens::icon( 'reset' );
	echo '</button></div><p class="catazilo-admin-error" hidden></p></div>';
};

/**
 * Miniature of each frontend layout. Shapes mirror the real CSS structure.
 *
 * @param string $kind 'single' or 'card'.
 * @param string $key  Layout key.
 * @return string SVG markup (fixed, no user input).
 */
$layout_svg = static function ( $kind, $key ) {
	$r = static function ( $x, $y, $w, $h, $rx, $class, $extra = '' ) {
		return '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="' . $rx . '" class="' . $class . '"' . ( $extra ? ' ' . $extra : '' ) . '/>';
	};
	$s = '';
	if ( 'single' === $kind ) {
		switch ( $key ) {
			case 'stacked':
				$s .= $r( 8, 6, 144, 27, 3, 'pv-faint' );
				$s .= $r( 13, 10, 14, 2.5, 1.25, 'pv-btn' ) . $r( 13, 15, 56, 8, 2, 'pv-line' );
				$s .= $r( 84, 11, 62, 3, 1.5, 'pv-soft' ) . $r( 84, 17, 50, 3, 1.5, 'pv-soft' );
				foreach ( array( 84, 104, 124 ) as $x ) {
					$s .= $r( $x, 24, 18, 5, 1.5, 'pv-card' );
				}
				foreach ( array( 37, 48, 59 ) as $y ) {
					$s .= $r( 8, $y, 10, 9, 1.5, 'pv-soft' );
				}
				$s .= $r( 21, 37, 80, 40, 3, 'pv-img' );
				$s .= $r( 106, 37, 46, 40, 3, 'pv-card' ) . $r( 111, 43, 30, 3, 1.5, 'pv-soft' ) . $r( 111, 49, 24, 3, 1.5, 'pv-soft' ) . $r( 111, 62, 36, 8, 4, 'pv-btn' );
				$s .= $r( 8, 82, 30, 3.5, 1.5, 'pv-line' ) . $r( 8, 88, 100, 2.5, 1.25, 'pv-soft' ) . $r( 8, 93, 144, 3, 1.5, 'pv-faint' );
				break;
			case 'gallery':
				foreach ( array( 8, 25, 42, 59 ) as $y ) {
					$s .= $r( 8, $y, 14, 14, 2, 'pv-soft' );
				}
				$s .= $r( 25, 8, 88, 65, 3, 'pv-img' );
				$s .= $r( 117, 8, 0.8, 65, 0.4, 'pv-soft' );
				$s .= $r( 122, 10, 12, 2.5, 1.25, 'pv-btn' ) . $r( 122, 15, 30, 5, 2, 'pv-line' ) . $r( 122, 24, 28, 2.5, 1.25, 'pv-soft' ) . $r( 122, 29, 24, 2.5, 1.25, 'pv-soft' );
				$s .= $r( 122, 37, 13, 7, 1.5, 'pv-faint' ) . $r( 137, 37, 13, 7, 1.5, 'pv-faint' ) . $r( 122, 50, 30, 7, 3.5, 'pv-btn' );
				$s .= $r( 8, 79, 18, 3, 1.5, 'pv-line' ) . $r( 30, 79, 18, 3, 1.5, 'pv-soft' ) . $r( 8, 84, 144, 0.8, 0.4, 'pv-soft' ) . $r( 8, 88, 110, 2.5, 1.25, 'pv-soft' ) . $r( 8, 93, 90, 2.5, 1.25, 'pv-soft' );
				break;
			case 'editorial':
				$s .= $r( 8, 7, 14, 2.5, 1.25, 'pv-btn' ) . $r( 8, 12, 82, 9, 2, 'pv-line' ) . $r( 8, 23, 56, 9, 2, 'pv-line' );
				$s .= $r( 104, 20, 48, 3, 1.5, 'pv-soft' ) . $r( 104, 26, 40, 3, 1.5, 'pv-soft' );
				$s .= $r( 8, 36, 144, 0.8, 0.4, 'pv-line' );
				$s .= $r( 8, 41, 82, 43, 3, 'pv-img' );
				foreach ( array( 8, 22, 36, 50 ) as $x ) {
					$s .= $r( $x, 87, 12, 8, 1.5, 'pv-soft' );
				}
				$s .= $r( 100, 52, 1.2, 28, 0.6, 'pv-btn' );
				foreach ( array( 53, 60, 67 ) as $y ) {
					$s .= $r( 105, $y, 46, 0.8, 0.4, 'pv-soft' ) . $r( 105, $y - 4, 16, 2.5, 1.25, 'pv-faint' );
				}
				$s .= $r( 105, 74, 30, 7, 3.5, 'pv-btn' );
				break;
			default: // split.
				foreach ( array( 8, 22, 36, 50 ) as $y ) {
					$s .= $r( 8, $y, 12, 12, 2, 'pv-soft' );
				}
				$s .= $r( 23, 8, 62, 62, 3, 'pv-img' );
				$s .= $r( 93, 10, 16, 2.5, 1.25, 'pv-btn' ) . $r( 93, 15, 54, 6, 2, 'pv-line' ) . $r( 93, 26, 50, 2.5, 1.25, 'pv-soft' ) . $r( 93, 31, 44, 2.5, 1.25, 'pv-soft' );
				$s .= $r( 93, 39, 26, 9, 1.5, 'pv-faint' ) . $r( 122, 39, 26, 9, 1.5, 'pv-faint' );
				$s .= $r( 93, 54, 40, 8, 4, 'pv-btn' ) . $r( 93, 67, 55, 0.8, 0.4, 'pv-soft' );
				$s .= $r( 8, 77, 18, 3, 1.5, 'pv-line' ) . $r( 30, 77, 18, 3, 1.5, 'pv-soft' ) . $r( 8, 82, 144, 0.8, 0.4, 'pv-soft' ) . $r( 8, 86, 120, 2.5, 1.25, 'pv-soft' ) . $r( 8, 91, 96, 2.5, 1.25, 'pv-soft' );
		}
	} else {
		foreach ( array( 14, 84 ) as $x ) {
			$w = 62;
			switch ( $key ) {
				case 'modern':
					$s .= $r( $x, 8, $w, 84, 4, 'pv-card' );
					$s .= $r( $x + 4, 12, $w - 8, 42, 3, 'pv-card' ) . $r( $x + 9, 16, $w - 18, 34, 2, 'pv-img' );
					$s .= $r( $x + 5, 59, 42, 4.5, 2, 'pv-line' ) . $r( $x + 5, 67, 34, 3, 1.5, 'pv-soft' );
					$s .= $r( $x, 76, $w, 16, 3, 'pv-btn' ) . $r( $x + 6, 82.5, 22, 3, 1.5, 'pv-white' ) . '<circle cx="' . ( $x + $w - 9 ) . '" cy="84" r="4.5" class="pv-white" opacity=".35"/>';
					break;
				case 'editorial':
					$s .= $r( $x, 6, $w, 58, 3, 'pv-img' );
					$s .= $r( $x, 68, 16, 2.5, 1.25, 'pv-btn' ) . $r( $x, 73, 50, 5, 2, 'pv-line' ) . $r( $x, 81, 40, 3, 1.5, 'pv-soft' );
					$s .= $r( $x, 88, $w, 0.8, 0.4, 'pv-soft' ) . $r( $x, 91, 22, 2.5, 1.25, 'pv-line' ) . '<circle cx="' . ( $x + $w - 3 ) . '" cy="92.5" r="2.6" class="pv-card"/>';
					break;
				case 'showcase':
					$s .= $r( $x, 8, $w, 84, 4, 'pv-img' ) . $r( $x, 46, $w, 46, 4, 'pv-shade' );
					$s .= $r( $x + 6, 58, 16, 2.5, 1.25, 'pv-white', 'opacity=".7"' ) . $r( $x + 6, 64, 40, 5, 2, 'pv-white' );
					$s .= '<circle cx="' . ( $x + 10 ) . '" cy="82" r="4.5" class="pv-white"/>' . $r( $x + 18, 80.5, 24, 3, 1.5, 'pv-white' );
					break;
				default: // minimal.
					$s .= $r( $x, 8, $w, 84, 4, 'pv-card' );
					$s .= $r( $x + 4, 12, $w - 8, 46, 3, 'pv-img' );
					$s .= $r( $x + 6, 63, 18, 2.5, 1.25, 'pv-soft' ) . $r( $x + 6, 68, 40, 4.5, 2, 'pv-line' ) . $r( $x + 6, 76, 32, 3, 1.5, 'pv-soft' );
					$s .= $r( $x + 6, 84, 20, 3, 1.5, 'pv-btn' ) . $r( $x + 28, 84.5, 5, 2, 1, 'pv-btn' );
			}
		}
	}
	return wp_kses( '<svg class="catazilo-admin-layout-svg" viewBox="0 0 160 100" preserveAspectRatio="xMidYMid meet" focusable="false" aria-hidden="true"><rect class="pv-bg" x="0" y="0" width="160" height="100" rx="6"/>' . $s . '</svg>', catazilo_kses_allowed_svg() );
};

$layout_picker = static function ( $name, $kind, $choices, $descriptions, $current, $label ) use ( $layout_svg, $field_name ) {
	echo '<div class="catazilo-admin-layout-picker" role="radiogroup" aria-label="' . esc_attr( $label ) . '">';
	foreach ( $choices as $key => $choice ) {
		$id = 'catazilo-admin-' . $name . '-' . $key;
		echo '<div class="catazilo-admin-layout-option">';
		echo '<input type="radio" class="catazilo-admin-layout-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field_name( $name ) ) . '" value="' . esc_attr( $key ) . '" ' . checked( $current, $key, false ) . ' aria-describedby="' . esc_attr( $id ) . '-desc" />';
		echo '<label class="catazilo-admin-layout-card" for="' . esc_attr( $id ) . '">';
		echo '<span class="catazilo-admin-layout-preview">' . $layout_svg( $kind, $key ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg() inside $layout_svg.
		echo '<span class="catazilo-admin-layout-meta"><span class="catazilo-admin-layout-radio" aria-hidden="true"></span><span class="catazilo-admin-layout-name">' . esc_html( $choice ) . '</span></span>';
		echo '<span class="catazilo-admin-layout-desc" id="' . esc_attr( $id ) . '-desc">' . esc_html( $descriptions[ $key ] ?? '' ) . '</span>';
		echo '</label></div>';
	}
	echo '</div>';
};

$panel_open = static function ( $slug ) use ( $active_tab, $tabs, $tab_intros ) {
	$active = $slug === $active_tab;
	echo '<section class="catazilo-admin-panel' . ( $active ? ' is-active' : '' ) . '" id="catazilo-admin-panel-' . esc_attr( $slug ) . '" role="tabpanel" aria-labelledby="catazilo-admin-tab-' . esc_attr( $slug ) . '" data-panel="' . esc_attr( $slug ) . '" tabindex="-1"' . ( $active ? '' : ' hidden' ) . '>';
	echo '<div class="catazilo-admin-panel-head"><h2 class="catazilo-admin-panel-title">' . esc_html( $tabs[ $slug ] ) . '</h2><p class="catazilo-admin-panel-intro">' . esc_html( $tab_intros[ $slug ] ) . '</p></div>';
};

$card_descriptions = array(
	'minimal'   => __( 'White card, quiet border, category label and a text-link call to action.', 'catazilo' ),
	'modern'    => __( 'Framed photo and a full-width action bar with an animated arrow.', 'catazilo' ),
	'editorial' => __( 'Borderless, tall cropped photo and magazine-style type.', 'catazilo' ),
	'showcase'  => __( 'Full-bleed photo with the name and action on a dark gradient.', 'catazilo' ),
);
$single_descriptions = array(
	'split'     => __( 'Gallery with a thumbnail rail left, sticky details right, tabs below.', 'catazilo' ),
	'stacked'   => __( 'Title band first, then gallery and an actions panel, then separate sections.', 'catazilo' ),
	'gallery'   => __( 'Oversized image with a large rail and a slim details column.', 'catazilo' ),
	'editorial' => __( 'Big headline, asymmetric image and text, magazine-style sections.', 'catazilo' ),
);
$icon_choices = array(
	'phone' => array(
		'phone'      => __( 'Phone', 'catazilo' ),
		'phone-call' => __( 'Phone call', 'catazilo' ),
		'none'       => __( 'No icon', 'catazilo' ),
	),
	'email' => array(
		'mail'      => __( 'Envelope', 'catazilo' ),
		'mail-open' => __( 'Open envelope', 'catazilo' ),
		'none'      => __( 'No icon', 'catazilo' ),
	),
	'location' => array(
		'map-pin'    => __( 'Location pin', 'catazilo' ),
		'map'        => __( 'Map', 'catazilo' ),
		'navigation' => __( 'Navigation', 'catazilo' ),
		'none'       => __( 'No icon', 'catazilo' ),
	),
);
$detected_accent = strtoupper( catazilo_detect_theme_accent() );
$archive_url     = get_post_type_archive_link( catazilo_post_type() );
?>
<div class="wrap catazilo-admin catazilo-app" data-catazilo-app data-active-tab="<?php echo esc_attr( $active_tab ); ?>">
	<?php // An empty h1 keeps WordPress admin notices from being injected inside the header card. ?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Catazilo Settings', 'catazilo' ); ?></h1>

	<header class="catazilo-admin-header">
		<nav class="catazilo-admin-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'catazilo' ); ?>">
			<ol>
				<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . catazilo_post_type() ) ); ?>"><?php esc_html_e( 'Catazilo', 'catazilo' ); ?></a></li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-settings&tab=dashboard' ) ); ?>" data-catazilo-admin-tab-link="dashboard"><?php esc_html_e( 'Settings', 'catazilo' ); ?></a></li>
				<li aria-current="page" data-catazilo-admin-crumb><?php echo esc_html( $tabs[ $active_tab ] ); ?></li>
			</ol>
		</nav>
		<div class="catazilo-admin-header-main">
			<div class="catazilo-admin-brand">
				<span class="catazilo-admin-logo" aria-hidden="true"><?php Admin_Screens::icon( 'box' ); ?></span>
				<div class="catazilo-admin-brand-text">
					<p class="catazilo-admin-title"><?php esc_html_e( 'Catazilo', 'catazilo' ); ?> <span class="catazilo-admin-version">v<?php echo esc_html( CATAZILO_VERSION ); ?></span></p>
					<p class="catazilo-admin-subtitle"><?php esc_html_e( 'Manage your catalog, storefront design and product pages in one place.', 'catazilo' ); ?></p>
				</div>
			</div>
			<div class="catazilo-admin-header-actions">
				<div class="catazilo-admin-search" role="search">
					<label class="screen-reader-text" for="catazilo-admin-search-input"><?php esc_html_e( 'Search settings', 'catazilo' ); ?></label>
					<span class="catazilo-admin-search-icon" aria-hidden="true"><?php Admin_Screens::icon( 'search' ); ?></span>
					<input type="search" id="catazilo-admin-search-input" class="catazilo-admin-search-input" placeholder="<?php esc_attr_e( 'Search settings…', 'catazilo' ); ?>" autocomplete="off" aria-controls="catazilo-admin-search-results" aria-expanded="false" aria-autocomplete="list" role="combobox" />
					<ul id="catazilo-admin-search-results" class="catazilo-admin-search-results" role="listbox" hidden></ul>
				</div>
				<a class="catazilo-admin-btn catazilo-admin-btn-secondary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . catazilo_post_type() ) ); ?>"><?php Admin_Screens::icon( 'plus' ); ?><span><?php esc_html_e( 'Add New Product', 'catazilo' ); ?></span></a>
				<button type="submit" form="catazilo-settings-form" class="catazilo-admin-btn catazilo-admin-btn-primary" data-catazilo-admin-save><?php esc_html_e( 'Save Changes', 'catazilo' ); ?></button>
			</div>
		</div>
	</header>

	<div class="catazilo-admin-nav">
		<label class="screen-reader-text" for="catazilo-admin-tab-select"><?php esc_html_e( 'Settings section', 'catazilo' ); ?></label>
		<div class="catazilo-admin-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'catazilo' ); ?>">
			<?php foreach ( $tabs as $slug => $label ) : ?>
				<?php $is_active = $slug === $active_tab; ?>
				<a class="catazilo-admin-tab<?php echo $is_active ? ' is-active' : ''; ?>" id="catazilo-admin-tab-<?php echo esc_attr( $slug ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-settings&tab=' . $slug ) ); ?>" role="tab" aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>" aria-controls="catazilo-admin-panel-<?php echo esc_attr( $slug ); ?>" tabindex="<?php echo $is_active ? '0' : '-1'; ?>" data-tab="<?php echo esc_attr( $slug ); ?>"><?php Admin_Screens::icon( $tab_icons[ $slug ] ); ?><span><?php echo esc_html( $label ); ?></span></a>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="catazilo-admin-notices" data-catazilo-admin-notices>
		<?php settings_errors( 'catazilo_settings' ); ?>
	</div>
	<div class="catazilo-admin-toast-region" aria-live="polite" aria-atomic="true" data-catazilo-admin-toasts></div>

	<?php $panel_open( 'dashboard' ); ?>
		<?php Catazilo\Admin_Overview::render_panel(); ?>
	</section>

	<form id="catazilo-settings-form" class="catazilo-admin-form" method="post" action="options.php" data-catazilo-admin-form>
		<?php settings_fields( 'catazilo_settings_group' ); ?>
		<input id="catazilo-active-tab" type="hidden" name="catazilo_active_tab" value="<?php echo esc_attr( $active_tab ); ?>" />

		<?php // ------------------------------------------------------------ General. ?>
		<?php $panel_open( 'general' ); ?>
			<?php $card_open( __( 'Catalog addresses', 'catazilo' ), __( 'These words appear in catalog, product and category URLs. Each one can be changed on its own; links that used a previous archive or product slug are redirected (301) to the new address, and the SEO sitemaps and canonical URLs follow automatically.', 'catazilo' ) ); ?>
				<?php
				$public_bases = catazilo_public_bases();
				$slug_fields  = array(
					'archive_base' => array(
						'label'   => __( 'Product archive slug', 'catazilo' ),
						'help'    => __( 'Address of the main catalog page. Default: products.', 'catazilo' ),
						'id'      => 'catazilo-admin-archive-base',
						'value'   => $public_bases['archive'],
						'suffix'  => '/',
						'kind'    => 'archive',
					),
					'single_base'  => array(
						'label'   => __( 'Single product slug', 'catazilo' ),
						'help'    => __( 'Word before each product name. Default: product. It may match the archive slug.', 'catazilo' ),
						'id'      => 'catazilo-admin-single-base',
						'value'   => $public_bases['product'],
						'suffix'  => '/product-name/',
						'kind'    => 'single',
					),
				);
				foreach ( $slug_fields as $slug_key => $slug_field ) :
					?>
					<?php $field_open( $slug_field['label'], $slug_field['id'], $slug_field['help'], array( 'data-catazilo-admin-keywords' => 'permalink slug url address base archive single product' ) ); ?>
						<?php
						$input(
							$slug_key,
							array(
								'id'          => $slug_field['id'],
								'maxlength'   => 60,
								'describedby' => $slug_field['id'] . '-example',
								'value'       => $slug_field['value'],
								'attrs'       => array(
									'required'         => 'required',
									'data-catazilo-admin-slug'    => '1',
									'data-catazilo-admin-example' => $slug_field['id'] . '-example',
								),
							)
						);
						?>
						<p class="catazilo-admin-example" id="<?php echo esc_attr( $slug_field['id'] ); ?>-example"><?php echo esc_html( home_url( '/' ) ); ?><strong data-catazilo-admin-example-slug><?php echo esc_html( $slug_field['value'] ); ?></strong><?php echo esc_html( $slug_field['suffix'] ); ?></p>
						<?php foreach ( Catazilo\Url_Router::conflicts( $slug_field['value'], $slug_field['kind'] ) as $conflict ) : ?>
							<p class="catazilo-admin-field-warning"><?php echo esc_html( $conflict ); ?></p>
						<?php endforeach; ?>
					<?php $field_close(); ?>
				<?php endforeach; ?>
				<?php $field_open( __( 'Category permalink base', 'catazilo' ), 'catazilo-admin-category-base', __( 'Must be different from the archive and product slugs.', 'catazilo' ) ); ?>
					<?php
					$input(
						'category_base',
						array(
							'id'          => 'catazilo-admin-category-base',
							'maxlength'   => 60,
							'describedby' => 'catazilo-admin-category-base-example',
							'attrs'       => array(
								'required'         => 'required',
								'data-catazilo-admin-slug'    => '1',
								'data-catazilo-admin-example' => 'catazilo-admin-category-base-example',
							),
						)
					);
					?>
					<p class="catazilo-admin-example" id="catazilo-admin-category-base-example"><?php echo esc_html( home_url( '/' ) ); ?><strong data-catazilo-admin-example-slug><?php echo esc_html( $settings['category_base'] ); ?></strong>/category-name/</p>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Product archive title', 'catazilo' ), 'catazilo-admin-archive-title', __( 'Heading of the main catalog page.', 'catazilo' ) ); ?>
					<?php
					$input(
						'archive_title',
						array(
							'id'        => 'catazilo-admin-archive-title',
							'maxlength' => 120,
						)
					);
					?>
				<?php $field_close(); ?>
				<?php if ( $archive_url ) : ?>
					<?php $field_open( __( 'Catalog page', 'catazilo' ), '', __( 'Current address of the product archive.', 'catazilo' ) ); ?>
						<div class="catazilo-admin-copy">
							<code class="catazilo-admin-copy-value"><?php echo esc_html( $archive_url ); ?></code>
							<button type="button" class="catazilo-admin-icon-btn" data-catazilo-admin-copy="<?php echo esc_attr( $archive_url ); ?>"><?php Admin_Screens::icon( 'copy' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Copy catalog address', 'catazilo' ); ?></span></button>
							<a class="catazilo-admin-icon-btn" href="<?php echo esc_url( $archive_url ); ?>" target="_blank" rel="noopener"><?php Admin_Screens::icon( 'external' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Open catalog (new tab)', 'catazilo' ); ?></span></a>
						</div>
					<?php $field_close(); ?>
				<?php endif; ?>
			<?php $card_close(); ?>

			<?php
			$cz_sitemap_defs   = class_exists( '\\Catazilo\\Sitemap_Manager' ) ? \Catazilo\Sitemap_Manager::admin_defs() : array();
			$cz_sitemap_active = class_exists( '\\Catazilo\\Sitemap_Manager' ) ? \Catazilo\Sitemap_Manager::map() : array();
			$cz_provider_label = class_exists( '\\Catazilo\\Sitemap_Manager' ) ? \Catazilo\Sitemap_Manager::provider_label() : '';
			$cz_index_url      = class_exists( '\\Catazilo\\Sitemap_Manager' ) ? \Catazilo\Sitemap_Manager::index_url() : '';
			?>
			<?php $card_open( __( 'SEO Sitemap Settings', 'catazilo' ), __( 'Manage sitemap URLs and search engine indexing for your product catalog.', 'catazilo' ), 'catazilo-admin-seo-sitemap-settings' ); ?>
				<div class="catazilo-admin-sitemap-status" data-catazilo-admin-field>
					<div class="catazilo-admin-sitemap-status-row">
						<span class="catazilo-admin-sitemap-status-label"><?php esc_html_e( 'Active provider', 'catazilo' ); ?></span>
						<span class="catazilo-admin-badge is-publish"><?php echo esc_html( $cz_provider_label ); ?></span>
					</div>
					<?php if ( $cz_index_url ) : ?>
						<div class="catazilo-admin-sitemap-status-row">
							<span class="catazilo-admin-sitemap-status-label"><?php esc_html_e( 'Sitemap index', 'catazilo' ); ?></span>
							<div class="catazilo-admin-copy">
								<code class="catazilo-admin-copy-value"><?php echo esc_html( $cz_index_url ); ?></code>
								<button type="button" class="catazilo-admin-icon-btn" data-catazilo-admin-copy="<?php echo esc_attr( $cz_index_url ); ?>"><?php Admin_Screens::icon( 'copy' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Copy sitemap index URL', 'catazilo' ); ?></span></button>
								<a class="catazilo-admin-icon-btn" href="<?php echo esc_url( $cz_index_url ); ?>" target="_blank" rel="noopener"><?php Admin_Screens::icon( 'external' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Open sitemap index', 'catazilo' ); ?></span></a>
							</div>
						</div>
					<?php endif; ?>
					<div class="catazilo-admin-sitemap-status-row">
						<span class="catazilo-admin-sitemap-status-label"><?php esc_html_e( 'Custom routes', 'catazilo' ); ?></span>
						<span class="catazilo-admin-badge <?php echo $cz_sitemap_active ? 'is-publish' : 'is-draft'; ?>">
							<?php
							echo $cz_sitemap_active
								? esc_html( sprintf( /* translators: %d: count. */ _n( '%d registered', '%d registered', count( $cz_sitemap_active ), 'catazilo' ), count( $cz_sitemap_active ) ) )
								: esc_html__( 'None active', 'catazilo' );
							?>
						</span>
					</div>
				</div>

				<?php foreach ( $cz_sitemap_defs as $sm_name => $sm_def ) : ?>
					<?php
					$sm_url       = class_exists( '\\Catazilo\\Sitemap_Manager' ) ? \Catazilo\Sitemap_Manager::url( $sm_name ) : home_url( '/' . $sm_def['slug'] . '.xml' );
					$sm_live      = isset( $cz_sitemap_active[ $sm_name ] );
					$sm_slug_id   = 'catazilo-admin-' . str_replace( '_', '-', $sm_def['slug_key'] );
					?>
					<div class="catazilo-admin-sitemap-block" data-catazilo-admin-field>
						<?php $switch( $sm_def['enabled_key'], $sm_def['label'] ); ?>
						<?php $field_open( __( 'Filename', 'catazilo' ), $sm_slug_id, __( 'Saved name controls the live .xml address.', 'catazilo' ) ); ?>
							<div class="catazilo-admin-sitemap-slug">
								<span class="catazilo-admin-sitemap-slug-prefix"><?php echo esc_html( untrailingslashit( home_url( '/' ) ) ); ?>/</span>
								<?php
								$input(
									$sm_def['slug_key'],
									array(
										'id'          => $sm_slug_id,
										'placeholder' => $sm_def['slug'],
										'size'        => 'md',
										'pattern'     => '[A-Za-z0-9\\-_]+',
										'maxlength'   => 80,
									)
								);
								?>
								<span class="catazilo-admin-sitemap-slug-suffix">.xml</span>
							</div>
						<?php $field_close(); ?>
						<?php $field_open( __( 'Live URL', 'catazilo' ) ); ?>
							<div class="catazilo-admin-copy">
								<code class="catazilo-admin-copy-value"><?php echo esc_html( $sm_url ); ?></code>
								<button type="button" class="catazilo-admin-icon-btn" data-catazilo-admin-copy="<?php echo esc_attr( $sm_url ); ?>"><?php Admin_Screens::icon( 'copy' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Copy sitemap URL', 'catazilo' ); ?></span></button>
								<a class="catazilo-admin-icon-btn" href="<?php echo esc_url( $sm_url ); ?>" target="_blank" rel="noopener"><?php Admin_Screens::icon( 'external' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Open sitemap', 'catazilo' ); ?></span></a>
								<span class="catazilo-admin-badge <?php echo $sm_live ? 'is-publish' : 'is-draft'; ?>">
									<?php echo $sm_live ? esc_html__( 'Active', 'catazilo' ) : esc_html__( 'Inactive', 'catazilo' ); ?>
								</span>
							</div>
						<?php $field_close(); ?>
					</div>
				<?php endforeach; ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Shortcodes', 'catazilo' ), __( 'Paste these into any page or post. Blocks with the same features are available in the block editor under Catazilo.', 'catazilo' ) ); ?>
				<ul class="catazilo-admin-code-list">
					<?php
					$shortcodes = array(
						'[catazilo filters="yes" limit="12" columns="3"]' => __( 'Complete catalog with a filter sidebar. Optional: brand, category, color, collection, tag, layout, orderby, order, container, max_width, pagination. See the Shortcode Generator tab.', 'catazilo' ),
						'[catazilo]'                                => __( 'Recommended. Complete catalog with filters, search, sorting and pagination. Optional: brand, category, color, tag, any attribute slug, filters="no", limit, columns, layout.', 'catazilo' ),
						'[catazilo_products limit="8" columns="4"]'  => __( 'Simple product grid. Optional: category, tag, orderby, show_toolbar="1".', 'catazilo' ),
						'[catazilo_featured_products ids="12,34"]'   => __( 'Hand-picked products by ID.', 'catazilo' ),
						'[catazilo_product id="12"]'                 => __( 'A single product summary.', 'catazilo' ),
						'[catazilo_categories columns="3"]'          => __( 'Category tiles with images and counts.', 'catazilo' ),
					);
					foreach ( $shortcodes as $code => $desc ) :
						?>
						<li class="catazilo-admin-code-item" data-catazilo-admin-field>
							<div class="catazilo-admin-copy">
								<code class="catazilo-admin-copy-value"><?php echo esc_html( $code ); ?></code>
								<button type="button" class="catazilo-admin-icon-btn" data-catazilo-admin-copy="<?php echo esc_attr( $code ); ?>"><?php Admin_Screens::icon( 'copy' ); ?><span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: shortcode. */ __( 'Copy %s', 'catazilo' ), $code ) ); ?></span></button>
							</div>
							<p class="catazilo-admin-help"><?php echo esc_html( $desc ); ?></p>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php $card_close(); ?>
		</section>

		<?php // ------------------------------------------------------------ Catalog. ?>
		<?php $panel_open( 'catalog' ); ?>
			<?php $card_open( __( 'Product card design', 'catazilo' ), __( 'One design for every product grid: the catalog, category pages, [catazilo] and grid shortcodes, blocks and related products. A shortcode can still pick another design with layout="minimal|modern|editorial|showcase".', 'catazilo' ) ); ?>
				<div data-catazilo-admin-field data-catazilo-admin-keywords="card design style layout minimal modern commerce editorial showcase grid shop archive">
					<?php $layout_picker( 'card_style', 'card', catazilo_card_styles(), $card_descriptions, catazilo_resolve_card_style(), __( 'Product card design', 'catazilo' ) ); ?>
				</div>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Grid and pagination', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Content width', 'catazilo' ), 'catazilo-admin-container-max-width', __( 'Maximum width of catalog, category and product pages.', 'catazilo' ) ); ?>
					<?php
					$input(
						'container_max_width',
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
				<?php $field_open( __( 'Products per page', 'catazilo' ), 'catazilo-admin-products-per-page', __( 'Between 1 and 100.', 'catazilo' ) ); ?>
					<?php
					$input(
						'products_per_page',
						array(
							'type' => 'number',
							'min'  => 1,
							'max'  => 100,
							'size' => 'sm',
						)
					);
					?>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Columns', 'catazilo' ), '', __( 'Maximum columns per screen size. Fewer columns are used automatically when cards would get too narrow.', 'catazilo' ) ); ?>
					<div class="catazilo-admin-inline-fields">
						<?php
						foreach ( array(
							'columns_desktop' => __( 'Desktop', 'catazilo' ),
							'columns_tablet'  => __( 'Tablet', 'catazilo' ),
							'columns_mobile'  => __( 'Mobile', 'catazilo' ),
						) as $col_key => $col_label ) :
							?>
							<div class="catazilo-admin-mini-field">
								<label for="catazilo-admin-<?php echo esc_attr( str_replace( '_', '-', $col_key ) ); ?>"><?php echo esc_html( $col_label ); ?></label>
								<?php
								$input(
									$col_key,
									array(
										'type' => 'number',
										'min'  => 1,
										'max'  => 6,
										'size' => 'xs',
									)
								);
								?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Default sorting', 'catazilo' ), 'catazilo-admin-default-sort' ); ?>
					<?php $select( 'default_sort', $sorts ); ?>
				<?php $field_close(); ?>
				<?php $switch( 'show_pagination', __( 'Show pagination', 'catazilo' ), __( 'Page numbers below the products when there is more than one page.', 'catazilo' ) ); ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Product cards', 'catazilo' ) ); ?>
				<?php $switch( 'show_card_excerpt', __( 'Show short descriptions', 'catazilo' ), __( 'Two lines of the short description under the title.', 'catazilo' ) ); ?>
				<?php $switch( 'show_card_category', __( 'Show category name', 'catazilo' ), __( 'Small label above the product title.', 'catazilo' ) ); ?>
				<?php $switch( 'show_card_brand', __( 'Show brand name', 'catazilo' ), __( 'Brand next to the category label. Products without a brand show nothing.', 'catazilo' ) ); ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Filter sidebar', 'catazilo' ), __( 'Headings, View More, value order and colors of the filter panel on catalog pages and [catazilo] shortcodes.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Heading prefix', 'catazilo' ), 'catazilo-admin-filter-heading-prefix', __( 'Optional text before each filter name: "Shop By" shows "Shop By Color". Leave empty to show only the name ("Color").', 'catazilo' ), array( 'data-catazilo-admin-keywords' => 'shop by prefix heading filter title' ) ); ?>
					<?php
					$input(
						'filter_heading_prefix',
						array(
							'maxlength'   => 60,
							'placeholder' => __( 'No prefix', 'catazilo' ),
						)
					);
					?>
				<?php $field_close(); ?>
				<?php $switch( 'filter_view_more', __( 'View More / View Less', 'catazilo' ), __( 'Show a fixed number of options per filter with a View More button instead of the full list. Only one filter is expanded at a time.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Options shown before View More', 'catazilo' ), 'catazilo-admin-filter-visible-count', __( 'Complete options per filter, between 1 and 50. View More appears only when a filter has more options.', 'catazilo' ) ); ?>
					<?php
					$input(
						'filter_visible_count',
						array(
							'type' => 'number',
							'min'  => 1,
							'max'  => 50,
							'size' => 'xs',
						)
					);
					?>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Initially expanded filter', 'catazilo' ), '', __( 'Applies when the page loads. Visitors can expand one filter at a time.', 'catazilo' ) ); ?>
					<?php
					$segmented(
						'filter_initial_group',
						array(
							'none'  => __( 'None', 'catazilo' ),
							'first' => __( 'First filter', 'catazilo' ),
						),
						__( 'Initially expanded filter', 'catazilo' )
					);
					?>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Filter value order', 'catazilo' ), '', __( 'Text is sorted alphabetically; sizes such as 2 mm, 7 1/4 in, 1-1/2 in or 12 mil are sorted by their actual value.', 'catazilo' ) ); ?>
					<?php
					$segmented(
						'filter_sort_order',
						array(
							'asc'  => __( 'A to Z', 'catazilo' ),
							'desc' => __( 'Z to A', 'catazilo' ),
						),
						__( 'Filter value order', 'catazilo' )
					);
					?>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Sticky header offset', 'catazilo' ), 'catazilo-admin-filter-sticky-offset', __( 'Height of a sticky theme header, so the desktop filter panel stays below it. Use 0 when the header does not stick.', 'catazilo' ) ); ?>
					<?php
					$input(
						'filter_sticky_offset',
						array(
							'type' => 'number',
							'min'  => 0,
							'max'  => 400,
							'unit' => 'px',
							'size' => 'sm',
						)
					);
					?>
				<?php $field_close(); ?>
				<div class="catazilo-admin-color-grid">
					<?php $color( 'sidebar_background', __( 'Background', 'catazilo' ) ); ?>
					<?php $color( 'sidebar_scrollbar', __( 'Scrollbar', 'catazilo' ) ); ?>
				</div>
			<?php $card_close(); ?>
		</section>

		<?php // ------------------------------------------------------------ Single product. ?>
		<?php $panel_open( 'single' ); ?>
			<?php $card_open( __( 'Single product layout', 'catazilo' ), __( 'Each layout arranges the same product content differently. The preview shows the real page structure.', 'catazilo' ) ); ?>
				<div data-catazilo-admin-field data-catazilo-admin-keywords="layout split stacked gallery editorial product page">
					<?php $layout_picker( 'single_layout', 'single', catazilo_single_layouts(), $single_descriptions, $settings['single_layout'], __( 'Single product layout', 'catazilo' ) ); ?>
				</div>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Quote and availability buttons', 'catazilo' ), __( 'These replace add-to-cart on every product page. A button is shown only when it has a link.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Quote button', 'catazilo' ), 'catazilo-admin-quote-label', __( 'Label and destination, for example your contact or quote form page.', 'catazilo' ) ); ?>
					<div class="catazilo-admin-pair">
						<div class="catazilo-admin-mini-field">
							<span class="catazilo-admin-mini-label" aria-hidden="true"><?php esc_html_e( 'Label', 'catazilo' ); ?></span>
							<?php
							$input(
								'quote_label',
								array(
									'id'        => 'catazilo-admin-quote-label',
									'maxlength' => 60,
								)
							);
							?>
						</div>
						<div class="catazilo-admin-mini-field">
							<label class="catazilo-admin-mini-label" for="catazilo-admin-quote-url"><?php esc_html_e( 'Link (URL)', 'catazilo' ); ?></label>
							<?php
							$input(
								'quote_url',
								array(
									'type'        => 'url',
									'id'          => 'catazilo-admin-quote-url',
									'placeholder' => 'https://example.com/quote/',
								)
							);
							?>
						</div>
					</div>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Availability button', 'catazilo' ), 'catazilo-admin-availability-label', __( 'Optional second button, for example a store locator or stock request page.', 'catazilo' ) ); ?>
					<div class="catazilo-admin-pair">
						<div class="catazilo-admin-mini-field">
							<span class="catazilo-admin-mini-label" aria-hidden="true"><?php esc_html_e( 'Label', 'catazilo' ); ?></span>
							<?php
							$input(
								'availability_label',
								array(
									'id'        => 'catazilo-admin-availability-label',
									'maxlength' => 60,
								)
							);
							?>
						</div>
						<div class="catazilo-admin-mini-field">
							<label class="catazilo-admin-mini-label" for="catazilo-admin-availability-url"><?php esc_html_e( 'Link (URL)', 'catazilo' ); ?></label>
							<?php
							$input(
								'availability_url',
								array(
									'type'        => 'url',
									'id'          => 'catazilo-admin-availability-url',
									'placeholder' => 'https://example.com/availability/',
								)
							);
							?>
						</div>
					</div>
				<?php $field_close(); ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Product contact details', 'catazilo' ), __( 'Shown on every product page. Leave a field empty to hide it.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Phone', 'catazilo' ), 'catazilo-admin-contact-phone', __( 'Visitors can tap the number to call. Spaces, dashes and brackets are fine.', 'catazilo' ) ); ?>
					<div class="catazilo-admin-pair catazilo-admin-pair--icon">
						<?php
						$input(
							'contact_phone',
							array(
								'type'        => 'tel',
								'placeholder' => '+1 555 010 0100',
								'maxlength'   => 40,
								'pattern'     => '[0-9+\(\)\-\.\s]*((ext|x)\.?\s*[0-9]+)?',
								'attrs'       => array( 'data-catazilo-admin-pattern-msg' => __( 'Use digits and + ( ) - . only.', 'catazilo' ) ),
							)
						);
						?>
						<div class="catazilo-admin-mini-field">
							<label class="screen-reader-text" for="catazilo-admin-contact-phone-icon"><?php esc_html_e( 'Phone icon', 'catazilo' ); ?></label>
							<?php $select( 'contact_phone_icon', $icon_choices['phone'] ); ?>
						</div>
					</div>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Email', 'catazilo' ), 'catazilo-admin-contact-email' ); ?>
					<div class="catazilo-admin-pair catazilo-admin-pair--icon">
						<?php
						$input(
							'contact_email',
							array(
								'type'        => 'email',
								'placeholder' => 'sales@example.com',
							)
						);
						?>
						<div class="catazilo-admin-mini-field">
							<label class="screen-reader-text" for="catazilo-admin-contact-email-icon"><?php esc_html_e( 'Email icon', 'catazilo' ); ?></label>
							<?php $select( 'contact_email_icon', $icon_choices['email'] ); ?>
						</div>
					</div>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Location or address', 'catazilo' ), 'catazilo-admin-contact-location' ); ?>
					<div class="catazilo-admin-pair catazilo-admin-pair--icon">
						<?php
						$input(
							'contact_location',
							array(
								'placeholder' => '123 Example Street, City',
								'maxlength'   => 200,
							)
						);
						?>
						<div class="catazilo-admin-mini-field">
							<label class="screen-reader-text" for="catazilo-admin-contact-location-icon"><?php esc_html_e( 'Location icon', 'catazilo' ); ?></label>
							<?php $select( 'contact_location_icon', $icon_choices['location'] ); ?>
						</div>
					</div>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Map link', 'catazilo' ), 'catazilo-admin-contact-map-url', __( 'Optional. Makes the address a link, for example to Google Maps.', 'catazilo' ) ); ?>
					<?php
					$input(
						'contact_map_url',
						array(
							'type'        => 'url',
							'placeholder' => 'https://maps.google.com/…',
							'size'        => 'lg',
						)
					);
					?>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Contact Us button', 'catazilo' ), 'catazilo-admin-contact-button-url', __( 'Optional. Shows a Contact Us button linking to this page.', 'catazilo' ) ); ?>
					<?php
					$input(
						'contact_button_url',
						array(
							'type'        => 'url',
							'placeholder' => 'https://example.com/contact/',
							'size'        => 'lg',
						)
					);
					?>
				<?php $field_close(); ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Button style', 'catazilo' ), __( 'Quote and product card buttons. Leave a color on Auto to follow the accent from Site Colors.', 'catazilo' ) ); ?>
				<div class="catazilo-admin-color-grid">
					<?php $color( 'btn_bg', __( 'Background', 'catazilo' ), true ); ?>
					<?php $color( 'btn_text', __( 'Text', 'catazilo' ), true ); ?>
					<?php $color( 'btn_hover_bg', __( 'Hover background', 'catazilo' ), true ); ?>
					<?php $color( 'btn_hover_text', __( 'Hover text', 'catazilo' ), true ); ?>
					<?php $color( 'btn_border_color', __( 'Border', 'catazilo' ), true ); ?>
				</div>
				<div class="catazilo-admin-subgroup">
					<h3 class="catazilo-admin-subtitle-sm"><?php esc_html_e( 'Shape and spacing', 'catazilo' ); ?></h3>
					<div class="catazilo-admin-inline-fields catazilo-admin-inline-fields--wrap">
						<?php
						foreach ( array(
							'btn_padding_top'    => array( __( 'Padding top', 'catazilo' ), 0, 80 ),
							'btn_padding_right'  => array( __( 'Padding right', 'catazilo' ), 0, 80 ),
							'btn_padding_bottom' => array( __( 'Padding bottom', 'catazilo' ), 0, 80 ),
							'btn_padding_left'   => array( __( 'Padding left', 'catazilo' ), 0, 80 ),
							'btn_border_radius'  => array( __( 'Corner radius', 'catazilo' ), 0, 999 ),
							'btn_border_width'   => array( __( 'Border width', 'catazilo' ), 0, 20 ),
						) as $num_key => $num ) :
							?>
							<div class="catazilo-admin-mini-field" data-catazilo-admin-field>
								<label for="catazilo-admin-<?php echo esc_attr( str_replace( '_', '-', $num_key ) ); ?>"><?php echo esc_html( $num[0] ); ?></label>
								<?php
								$input(
									$num_key,
									array(
										'type' => 'number',
										'min'  => $num[1],
										'max'  => $num[2],
										'unit' => 'px',
										'size' => 'xs',
									)
								);
								?>
							</div>
						<?php endforeach; ?>
					</div>
					<p class="catazilo-admin-help"><?php esc_html_e( 'Card arrow buttons stay circular and ignore padding.', 'catazilo' ); ?></p>
				</div>
				<div class="catazilo-admin-subgroup">
					<h3 class="catazilo-admin-subtitle-sm"><?php esc_html_e( 'Availability button colors', 'catazilo' ); ?></h3>
					<div class="catazilo-admin-color-grid">
						<?php $color( 'availability_bg', __( 'Background', 'catazilo' ) ); ?>
						<?php $color( 'availability_text', __( 'Text', 'catazilo' ) ); ?>
					</div>
				</div>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Page sections', 'catazilo' ), __( 'Choose what appears on product pages. Sections without content are always hidden.', 'catazilo' ) ); ?>
				<div class="catazilo-admin-switch-grid">
					<?php $switch( 'show_breadcrumbs', __( 'Breadcrumbs', 'catazilo' ) ); ?>
					<?php $switch( 'show_short_description', __( 'Short description', 'catazilo' ) ); ?>
					<?php $switch( 'show_vendor', __( 'Brand name', 'catazilo' ) ); ?>
					<?php $switch( 'show_collection', __( 'Category name', 'catazilo' ) ); ?>
					<?php $switch( 'show_tags', __( 'Tags', 'catazilo' ) ); ?>
					<?php $switch( 'show_attributes', __( 'Specifications', 'catazilo' ) ); ?>
					<?php $switch( 'show_related', __( 'Related products', 'catazilo' ) ); ?>
				</div>
				<?php $field_open( __( 'Number of related products', 'catazilo' ), 'catazilo-admin-related-count', __( 'Between 0 and 12.', 'catazilo' ), array( 'data-catazilo-admin-depends' => 'show_related' ) ); ?>
					<?php
					$input(
						'related_count',
						array(
							'type' => 'number',
							'min'  => 0,
							'max'  => 12,
							'size' => 'xs',
						)
					);
					?>
				<?php $field_close(); ?>
			<?php $card_close(); ?>
		</section>

		<?php // ------------------------------------------------------------ Categories & Brands. ?>
		<?php $panel_open( 'categories' ); ?>
			<?php $card_open( __( 'Catalog labels', 'catazilo' ), __( 'The names visitors and editors see for categories and brands. Only labels change: URLs, products and assignments stay the same.', 'catazilo' ) ); ?>
				<div class="catazilo-admin-label-grid">
					<?php
					foreach ( array(
						'collection_label'    => __( 'Category, plural', 'catazilo' ),
						'collection_singular' => __( 'Category, singular', 'catazilo' ),
						'vendor_label'        => __( 'Brand, plural', 'catazilo' ),
						'vendor_singular'     => __( 'Brand, singular', 'catazilo' ),
					) as $label_key => $label_name ) :
						?>
						<div class="catazilo-admin-mini-field" data-catazilo-admin-field>
							<label for="catazilo-admin-<?php echo esc_attr( str_replace( '_', '-', $label_key ) ); ?>"><?php echo esc_html( $label_name ); ?></label>
							<?php
							$input(
								$label_key,
								array(
									'maxlength'   => 60,
									'placeholder' => (string) $defaults[ $label_key ],
									'size'        => 'full',
								)
							);
							?>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="catazilo-admin-button-row">
					<a class="catazilo-admin-btn catazilo-admin-btn-secondary" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'category' ) . '&post_type=' . catazilo_post_type() ) ); ?>"><?php Admin_Screens::icon( 'folder' ); ?><span><?php echo esc_html( sprintf( /* translators: %s: plural category label. */ __( 'Manage %s', 'catazilo' ), catazilo_catalog_label( 'collection' ) ) ); ?></span></a>
					<a class="catazilo-admin-btn catazilo-admin-btn-secondary" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'brand' ) . '&post_type=' . catazilo_post_type() ) ); ?>"><?php Admin_Screens::icon( 'award' ); ?><span><?php echo esc_html( sprintf( /* translators: %s: plural brand label. */ __( 'Manage %s', 'catazilo' ), catazilo_catalog_label( 'vendor' ) ) ); ?></span></a>
				</div>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Category pages', 'catazilo' ), __( 'What appears at the top of each category page.', 'catazilo' ) ); ?>
				<?php $switch( 'show_category_image', __( 'Category image', 'catazilo' ), __( 'Set the image when editing a category.', 'catazilo' ) ); ?>
				<?php $switch( 'show_category_description', __( 'Category description', 'catazilo' ) ); ?>
				<?php $switch( 'show_subcategories', __( 'Subcategories', 'catazilo' ), __( 'Tiles linking to child categories.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Subcategory columns', 'catazilo' ), 'catazilo-admin-category-columns', __( 'Between 1 and 6.', 'catazilo' ), array( 'data-catazilo-admin-depends' => 'show_subcategories' ) ); ?>
					<?php
					$input(
						'category_columns',
						array(
							'type' => 'number',
							'min'  => 1,
							'max'  => 6,
							'size' => 'xs',
						)
					);
					?>
				<?php $field_close(); ?>
			<?php $card_close(); ?>
		</section>

		<?php // ------------------------------------------------------------ Images. ?>
		<?php $panel_open( 'images' ); ?>
			<?php $card_open( __( 'Product card images', 'catazilo' ), __( 'Images are shown whole and centered. Media Library files are never modified.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Image proportions', 'catazilo' ), '', __( 'Square gives every card the same image area (recommended).', 'catazilo' ) ); ?>
					<?php
					$segmented(
						'image_ratio',
						array(
							'square'   => __( 'Square 1:1', 'catazilo' ),
							'portrait' => __( 'Portrait 4:5', 'catazilo' ),
							'original' => __( 'Original', 'catazilo' ),
						),
						__( 'Image proportions', 'catazilo' )
					);
					?>
					<div class="catazilo-admin-ratio-preview" aria-hidden="true">
						<span class="catazilo-admin-ratio-box" data-catazilo-admin-ratio-preview="<?php echo esc_attr( $settings['image_ratio'] ); ?>"><span></span></span>
					</div>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Card title font', 'catazilo' ), '', __( 'Used for product card, related product and quick view titles.', 'catazilo' ) ); ?>
					<?php
					$segmented(
						'card_title_font',
						array(
							'theme' => __( 'Theme font', 'catazilo' ),
							'serif' => __( 'Classic serif', 'catazilo' ),
						),
						__( 'Card title font', 'catazilo' )
					);
					?>
				<?php $field_close(); ?>
				<?php $field_open( __( 'Placeholder image', 'catazilo' ), '', __( 'Shown when a product has no images.', 'catazilo' ) ); ?>
					<div class="catazilo-admin-media">
						<div id="catazilo-placeholder-preview" class="catazilo-admin-media-preview">
							<?php
							if ( $settings['placeholder_id'] && wp_attachment_is_image( $settings['placeholder_id'] ) ) {
								echo wp_get_attachment_image( $settings['placeholder_id'], 'thumbnail' );
							} else {
								echo '<img src="' . esc_url( CATAZILO_URL . 'assets/images/placeholder.svg' ) . '" alt="" data-catazilo-admin-default-placeholder />';
							}
							?>
						</div>
						<input type="hidden" id="catazilo-placeholder" name="<?php echo esc_attr( $field_name( 'placeholder_id' ) ); ?>" value="<?php echo esc_attr( (string) $settings['placeholder_id'] ); ?>" />
						<div class="catazilo-admin-media-actions">
							<button type="button" class="catazilo-admin-btn catazilo-admin-btn-secondary catazilo-select-image" data-target="catazilo-placeholder" data-preview="catazilo-placeholder-preview"><?php esc_html_e( 'Choose image', 'catazilo' ); ?></button>
							<button type="button" class="catazilo-admin-btn catazilo-admin-btn-ghost catazilo-clear-image" data-target="catazilo-placeholder" data-preview="catazilo-placeholder-preview" data-default-src="<?php echo esc_url( CATAZILO_URL . 'assets/images/placeholder.svg' ); ?>"><?php esc_html_e( 'Use default', 'catazilo' ); ?></button>
						</div>
					</div>
				<?php $field_close(); ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Product gallery', 'catazilo' ), __( 'The featured image comes first, followed by the gallery images. Repeated images are shown once.', 'catazilo' ) ); ?>
				<?php $switch( 'show_gallery', __( 'Show gallery images', 'catazilo' ), __( 'When off, only the featured image is shown.', 'catazilo' ) ); ?>
				<?php $switch( 'enable_lightbox', __( 'Full-screen viewer', 'catazilo' ), __( 'Click an image to open it full screen with next and previous controls.', 'catazilo' ) ); ?>
				<?php $field_open( __( 'Thumbnail image size', 'catazilo' ), '', __( 'Medium is sharper on high-density screens but downloads more data.', 'catazilo' ), array( 'data-catazilo-admin-depends' => 'show_gallery' ) ); ?>
					<?php
					$segmented(
						'gallery_thumb_size',
						array(
							'thumbnail' => __( 'Thumbnail', 'catazilo' ),
							'medium'    => __( 'Medium', 'catazilo' ),
						),
						__( 'Thumbnail image size', 'catazilo' )
					);
					?>
				<?php $field_close(); ?>
			<?php $card_close(); ?>
		</section>

		<?php // ------------------------------------------------------------ Site colors. ?>
		<?php $panel_open( 'site-colors' ); ?>
			<div class="catazilo-admin-two-col">
				<?php $card_open( __( 'Accent color', 'catazilo' ), __( 'Used for buttons, links, active filters and highlights on catalog and product pages only. Other parts of your theme are not changed.', 'catazilo' ) ); ?>
					<?php $field_open( __( 'Color source', 'catazilo' ), '' ); ?>
						<?php
						$segmented(
							'brand_color_mode',
							array(
								'auto'   => __( 'Auto (theme)', 'catazilo' ),
								'custom' => __( 'Custom', 'catazilo' ),
							),
							__( 'Color source', 'catazilo' )
						);
						?>
					<?php $field_close(); ?>
					<div class="catazilo-admin-detected" data-catazilo-admin-show-when="brand_color_mode=auto">
						<span class="catazilo-admin-detected-swatch" style="background:<?php echo esc_attr( $detected_accent ); ?>" aria-hidden="true"></span>
						<span>
							<?php
							printf(
								/* translators: %s: HEX color. */
								esc_html__( 'Detected from the active theme: %s', 'catazilo' ),
								'<code>' . esc_html( $detected_accent ) . '</code>'
							);
							?>
						</span>
						<button type="button" class="catazilo-admin-btn catazilo-admin-btn-ghost catazilo-admin-btn-sm" data-catazilo-use-detected="<?php echo esc_attr( $detected_accent ); ?>"><?php esc_html_e( 'Use as custom accent', 'catazilo' ); ?></button>
					</div>
					<div class="catazilo-admin-color-grid" data-catazilo-admin-show-when="brand_color_mode=custom">
						<?php $color( 'brand_custom_accent', __( 'Accent', 'catazilo' ) ); ?>
						<?php $color( 'brand_custom_hover', __( 'Accent hover', 'catazilo' ) ); ?>
					</div>
					<p class="catazilo-admin-help"><?php esc_html_e( 'Auto reads the theme palette (theme.json), Customizer colors and common theme CSS variables. Themes without a recognizable accent fall back to neutral gray; choose Custom for an exact color. Button colors set on the Single Product tab always take priority.', 'catazilo' ); ?></p>
				<?php $card_close(); ?>

				<section class="catazilo-admin-card catazilo-admin-preview-card" aria-labelledby="catazilo-admin-color-preview-title">
					<header class="catazilo-admin-card-head"><div><h2 class="catazilo-admin-card-title" id="catazilo-admin-color-preview-title"><?php esc_html_e( 'Live preview', 'catazilo' ); ?></h2><p class="catazilo-admin-card-desc"><?php esc_html_e( 'Updates as you change colors. Fonts follow your theme on the site.', 'catazilo' ); ?></p></div></header>
					<div class="catazilo-admin-card-body">
						<div class="catazilo-admin-color-preview" data-catazilo-admin-color-preview data-detected="<?php echo esc_attr( $detected_accent ); ?>">
							<div class="pcp-card">
								<span class="pcp-image" aria-hidden="true"></span>
								<span class="pcp-kicker"><?php echo esc_html( catazilo_catalog_label( 'collection_singular' ) ); ?></span>
								<span class="pcp-title"><?php esc_html_e( 'Sample product name', 'catazilo' ); ?></span>
								<span class="pcp-link"><?php esc_html_e( 'View details', 'catazilo' ); ?></span>
							</div>
							<div class="pcp-actions">
								<span class="pcp-btn" data-pcp-quote><?php echo esc_html( $settings['quote_label'] ); ?></span>
								<span class="pcp-btn pcp-btn-alt" data-pcp-availability><?php echo esc_html( $settings['availability_label'] ); ?></span>
							</div>
							<p class="pcp-hover-note"><?php esc_html_e( 'Hover the first button to preview the hover colors.', 'catazilo' ); ?></p>
						</div>
					</div>
				</section>
			</div>
		</section>

		<?php include CATAZILO_PATH . 'admin/views/shortcode-builder.php'; ?>

		<?php // ------------------------------------------------------------ Advanced. ?>
		<?php $panel_open( 'advanced' ); ?>
			<?php $card_open( __( 'Frontend assets', 'catazilo' ), __( 'Plugin files load only on catalog pages and pages that use Catazilo shortcodes or blocks.', 'catazilo' ) ); ?>
				<?php $switch( 'enable_css', __( 'Load plugin CSS', 'catazilo' ), __( 'Turn off only if your theme fully styles Catazilo markup.', 'catazilo' ) ); ?>
				<?php $switch( 'enable_js', __( 'Load plugin JavaScript', 'catazilo' ), __( 'Filters work without JavaScript. Gallery switching, the full-screen viewer and quick view need it.', 'catazilo' ) ); ?>
			<?php $card_close(); ?>

			<?php $card_open( __( 'Troubleshooting', 'catazilo' ) ); ?>
				<?php $switch( 'debug_log', __( 'Write plugin messages to the PHP error log', 'catazilo' ), __( 'Useful when diagnosing imports. Leave off on production sites.', 'catazilo' ) ); ?>
			<?php $card_close(); ?>

			<section class="catazilo-admin-card catazilo-admin-danger-zone" aria-labelledby="catazilo-admin-danger-title">
				<header class="catazilo-admin-card-head"><div><h2 class="catazilo-admin-card-title" id="catazilo-admin-danger-title"><?php Admin_Screens::icon( 'alert' ); ?> <?php esc_html_e( 'Data and reset', 'catazilo' ); ?></h2><p class="catazilo-admin-card-desc"><?php esc_html_e( 'Actions here can remove data. Read each description carefully.', 'catazilo' ); ?></p></div></header>
				<div class="catazilo-admin-card-body">
					<?php $switch( 'delete_data_on_uninstall', __( 'Delete all catalog data when the plugin is deleted', 'catazilo' ), __( 'Removes products, categories, brands, tags, attributes and settings when you delete Catazilo from the Plugins screen. Media Library files are never deleted. Deactivating never deletes data.', 'catazilo' ) ); ?>
					<div class="catazilo-admin-danger-warning" data-catazilo-admin-show-when="delete_data_on_uninstall=1" role="note">
						<?php Admin_Screens::icon( 'alert' ); ?>
						<span><?php esc_html_e( 'Permanent deletion is enabled. Deleting the plugin will erase your catalog and cannot be undone. Keep this off unless you are removing the catalog for good.', 'catazilo' ); ?></span>
					</div>
					<div class="catazilo-admin-field catazilo-admin-field--action">
						<div class="catazilo-admin-field-label">
							<span class="catazilo-admin-label-text"><?php esc_html_e( 'Restore default settings', 'catazilo' ); ?></span>
							<p class="catazilo-admin-help"><?php esc_html_e( 'Resets layouts, colors, display options and asset settings. Products, permalinks, labels, contact details, button links and the uninstall choice are kept.', 'catazilo' ); ?></p>
						</div>
						<div class="catazilo-admin-field-control">
							<button type="button" class="catazilo-admin-btn catazilo-admin-btn-danger" data-catazilo-admin-reset><?php Admin_Screens::icon( 'reset' ); ?><span><?php esc_html_e( 'Restore defaults…', 'catazilo' ); ?></span></button>
						</div>
					</div>
				</div>
			</section>
		</section>

		<div class="catazilo-admin-savebar" data-catazilo-admin-savebar>
			<p class="catazilo-admin-save-state" data-catazilo-admin-save-state aria-live="polite"><span class="catazilo-admin-dot" aria-hidden="true"></span><span data-catazilo-admin-save-text><?php esc_html_e( 'All changes saved', 'catazilo' ); ?></span></p>
			<div class="catazilo-admin-savebar-actions">
				<button type="button" class="catazilo-admin-btn catazilo-admin-btn-ghost" data-catazilo-admin-discard disabled><?php esc_html_e( 'Discard changes', 'catazilo' ); ?></button>
				<button type="submit" class="catazilo-admin-btn catazilo-admin-btn-primary" data-catazilo-admin-save><?php esc_html_e( 'Save Changes', 'catazilo' ); ?></button>
			</div>
		</div>
	</form>
</div>
