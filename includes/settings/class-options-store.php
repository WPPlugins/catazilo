<?php
/**
 * Plugin settings.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings API registration and sanitization.
 */
class Options_Store {
	/**
	 * Register the setting.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'wp_ajax_catazilo_save_settings', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_catazilo_reset_settings', array( __CLASS__, 'ajax_reset' ) );
		add_filter( 'wp_redirect', array( __CLASS__, 'keep_tab_after_save' ), 10, 1 );
	}

	/**
	 * Settings keys that a reset never touches: site content, URLs and the
	 * user's own CSS. Resetting design options must not change public URLs.
	 *
	 * @return string[]
	 */
	public static function reset_preserved_keys() {
		return array(
			'archive_base',
			'single_base',
			'category_base',
			'tag_base',
			'archive_title',
			'collection_label',
			'collection_singular',
			'vendor_label',
			'vendor_singular',
			'contact_phone',
			'contact_email',
			'contact_location',
			'contact_map_url',
			'contact_button_url',
			'quote_url',
			'availability_url',
			'delete_data_on_uninstall',
		);
	}

	/**
	 * Verify an AJAX settings request: nonce and capability.
	 *
	 * @return void
	 */
	private static function verify_ajax_request() {
		if ( ! check_ajax_referer( 'catazilo_settings_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again. Your changes are still in the form.', 'catazilo' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage these settings.', 'catazilo' ) ), 403 );
		}
	}

	/**
	 * Messages queued by the sanitize callback (add_settings_error()).
	 *
	 * @return string[]
	 */
	private static function collect_messages() {
		global $wp_settings_errors;
		$messages = array();
		foreach ( get_settings_errors( 'catazilo_settings' ) as $error ) {
			if ( ! empty( $error['message'] ) && 'settings_updated' !== ( $error['code'] ?? '' ) ) {
				$messages[] = wp_strip_all_tags( (string) $error['message'] );
			}
		}
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return array_values( array_unique( $messages ) );
	}

	/**
	 * Save the settings form without a page reload. The same sanitize callback
	 * used by options.php runs here (update_option() applies it), so both paths
	 * store identical values.
	 *
	 * @return void
	 */
	public static function ajax_save() {
		self::verify_ajax_request();

		$raw = isset( $_POST['catazilo_settings'] ) ? wp_unslash( $_POST['catazilo_settings'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Nonce and capability verified in self::verify_ajax_request(); sanitized by the registered sanitize callback self::sanitize().
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'No settings were received. Nothing was changed.', 'catazilo' ) ), 400 );
		}

		$before = get_option( 'catazilo_settings', array() );
		// update_option() runs the registered sanitize callback (self::sanitize).
		if ( ! has_filter( 'sanitize_option_catazilo_settings' ) ) {
			self::register();
		}
		update_option( 'catazilo_settings', $raw );
		$after    = get_option( 'catazilo_settings', array() );
		$warnings = self::collect_messages();

		wp_send_json_success(
			array(
				'message'  => __( 'Settings saved.', 'catazilo' ),
				'changed'  => $before !== $after,
				'warnings' => $warnings,
				'settings' => self::client_values( is_array( $after ) ? $after : array() ),
			)
		);
	}

	/**
	 * Restore default design and display settings. URLs, labels, contact
	 * details and links are kept.
	 *
	 * @return void
	 */
	public static function ajax_reset() {
		self::verify_ajax_request();

		$current  = catazilo_get_settings();
		$defaults = catazilo_default_settings();
		$next     = $defaults;
		foreach ( self::reset_preserved_keys() as $key ) {
			if ( array_key_exists( $key, $current ) ) {
				$next[ $key ] = $current[ $key ];
			}
		}
		// Write the merged array directly: the sanitize callback treats missing
		// checkbox keys as "off", which is not what a reset means.
		remove_all_filters( 'sanitize_option_catazilo_settings' );
		update_option( 'catazilo_settings', $next );

		wp_send_json_success(
			array(
				'message' => __( 'Default settings restored. Your products, URLs, labels and contact details were kept.', 'catazilo' ),
			)
		);
	}

	/**
	 * Values the settings screen shows after a save (normalized by sanitize).
	 *
	 * @param array<string, mixed> $values Stored settings.
	 * @return array<string, scalar>
	 */
	private static function client_values( $values ) {
		$out = array();
		foreach ( $values as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Without JavaScript the form posts to options.php, which redirects back to
	 * the referer. Keep the tab the user was on in that redirect so the page
	 * reopens on the same tab and never on the Dashboard.
	 *
	 * @param string $location Redirect URL.
	 * @return string
	 */
	public static function keep_tab_after_save( $location ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php verified the nonce already.
		if ( empty( $_POST['option_page'] ) || 'catazilo_settings_group' !== $_POST['option_page'] || empty( $_POST['catazilo_active_tab'] ) ) {
			return $location;
		}
		$tab = sanitize_key( wp_unslash( $_POST['catazilo_active_tab'] ) );
		// phpcs:enable
		if ( ! in_array( $tab, array_keys( self::tabs() ), true ) || false === strpos( $location, 'page=catazilo-settings' ) ) {
			return $location;
		}
		return add_query_arg( 'tab', $tab, $location );
	}

	/**
	 * Settings screen tabs (slug => label).
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		return array(
			'dashboard'   => __( 'Dashboard', 'catazilo' ),
			'general'     => __( 'General', 'catazilo' ),
			'catalog'     => __( 'Catalog', 'catazilo' ),
			'single'      => __( 'Single Product', 'catazilo' ),
			'categories'  => __( 'Categories & Brands', 'catazilo' ),
			'images'      => __( 'Images', 'catazilo' ),
			'site-colors' => __( 'Site Colors', 'catazilo' ),
			'shortcodes'  => __( 'Shortcode Generator', 'catazilo' ),
			'advanced'    => __( 'Advanced', 'catazilo' ),
		);
	}

	/**
	 * Active tab for the current request. Read from the URL on the server so
	 * the correct panel is in the first paint; JavaScript never has to switch.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'dashboard';
	}

	/**
	 * Store defaults without overwriting existing settings.
	 *
	 * @return void
	 */
	public static function install_defaults() {
		if ( false === get_option( 'catazilo_settings', false ) ) {
			add_option( 'catazilo_settings', catazilo_default_settings(), '', false );
		}
	}

	/**
	 * Register the single settings option.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'catazilo_settings_group',
			'catazilo_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => catazilo_default_settings(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize the settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$current  = catazilo_get_settings();
		$defaults = catazilo_default_settings();
		$input    = is_array( $input ) ? $input : array();
		$clean    = $current;

		/*
		 * Flatten malformed nested arrays so (string) casts never become "Array"
		 * and so unexpected structures cannot leak into error messages or options.
		 * Scalar fields only: non-scalars become empty strings before field rules run.
		 */
		foreach ( $input as $field => $value ) {
			if ( ! is_string( $field ) ) {
				unset( $input[ $field ] );
				continue;
			}
			if ( is_array( $value ) || is_object( $value ) ) {
				$input[ $field ] = '';
			}
		}

		$current_bases = catazilo_public_bases();
		$labels        = array(
			'archive_base' => __( 'Product archive slug', 'catazilo' ),
			'single_base'  => __( 'Single product slug', 'catazilo' ),
		);
		foreach ( array( 'archive_base' => 'archive', 'single_base' => 'product' ) as $key => $kind ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$clean[ $key ] = $current_bases[ $kind ];
				continue;
			}
			// Never put raw user input into messages — only a sanitized slug preview.
			$slug_preview = sanitize_title( is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '' );
			$slug         = $slug_preview;
			if ( '' === $slug || in_array( $slug, catazilo_reserved_bases(), true ) ) {
				$display = '' !== $slug_preview ? $slug_preview : __( '(invalid)', 'catazilo' );
				add_settings_error(
					'catazilo_settings',
					'catazilo_' . $key . '_invalid',
					sprintf(
						/* translators: 1: setting name, 2: sanitized slug preview (never raw input). */
						__( '%1$s: "%2$s" cannot be used because WordPress uses it. The previous value was kept.', 'catazilo' ),
						$labels[ $key ],
						$display
					)
				);
				$slug = $current_bases[ $kind ];
			}
			$clean[ $key ] = $slug;
		}
		$clean['category_base'] = catazilo_sanitize_base(
			is_scalar( $input['category_base'] ?? '' ) ? (string) ( $input['category_base'] ?? '' ) : '',
			$defaults['category_base']
		);
		$clean['tag_base'] = array_key_exists( 'tag_base', $input )
			? catazilo_sanitize_base( is_scalar( $input['tag_base'] ) ? (string) $input['tag_base'] : '', $defaults['tag_base'] )
			: $current['tag_base'];

		// The archive and single slugs may be equal (/products/ and /products/name/);
		// every other combination must be unique.
		$bases = array_unique( array( $clean['archive_base'], $clean['single_base'] ) );
		$bases = array_merge( $bases, array( $clean['category_base'], $clean['tag_base'] ) );
		if ( count( $bases ) !== count( array_unique( $bases ) ) ) {
			add_settings_error(
				'catazilo_settings',
				'catazilo_base_collision',
				__( 'The product archive and single product slugs must be different from the category and tag bases, and the category and tag bases from each other. The previous addresses were kept.', 'catazilo' )
			);
			$clean['archive_base']  = $current_bases['archive'];
			$clean['single_base']   = $current_bases['product'];
			$clean['category_base'] = $current['category_base'];
			$clean['tag_base']      = $current['tag_base'];
		}

		foreach ( array( 'archive_base' => 'archive', 'single_base' => 'single' ) as $key => $kind ) {
			if ( $clean[ $key ] === ( 'archive' === $kind ? $current_bases['archive'] : $current_bases['product'] ) ) {
				continue;
			}
			foreach ( Url_Router::conflicts( $clean[ $key ], $kind ) as $conflict ) {
				add_settings_error( 'catazilo_settings', 'catazilo_' . $key . '_conflict', $labels[ $key ] . ': ' . $conflict, 'warning' );
			}
		}

		$archive_title = sanitize_text_field( $input['archive_title'] ?? '' );
		$clean['archive_title'] = '' !== $archive_title ? $archive_title : $defaults['archive_title'];

		$clean['products_per_page'] = max( 1, min( 100, absint( $input['products_per_page'] ?? $defaults['products_per_page'] ) ) );
		$clean['columns_desktop']   = max( 1, min( 6, absint( $input['columns_desktop'] ?? $defaults['columns_desktop'] ) ) );
		$clean['columns_tablet']    = max( 1, min( 6, absint( $input['columns_tablet'] ?? $defaults['columns_tablet'] ) ) );
		$clean['columns_mobile']    = max( 1, min( 6, absint( $input['columns_mobile'] ?? $defaults['columns_mobile'] ) ) );
		$clean['related_count']     = max( 0, min( 12, absint( $input['related_count'] ?? $defaults['related_count'] ) ) );
		$clean['category_columns']  = max( 1, min( 6, absint( $input['category_columns'] ?? $defaults['category_columns'] ) ) );
		$clean['placeholder_id']    = absint( $input['placeholder_id'] ?? 0 );

		if ( $clean['placeholder_id'] && ! wp_attachment_is_image( $clean['placeholder_id'] ) ) {
			$clean['placeholder_id'] = 0;
		}

		$sorts = array_keys( catazilo_sort_options() );
		$sort  = sanitize_key( $input['default_sort'] ?? $defaults['default_sort'] );
		$clean['default_sort'] = in_array( $sort, $sorts, true ) ? $sort : $defaults['default_sort'];

		$ratios = array( 'square', 'portrait', 'original' );
		$ratio  = sanitize_key( $input['image_ratio'] ?? $defaults['image_ratio'] );
		$clean['image_ratio'] = in_array( $ratio, $ratios, true ) ? $ratio : $defaults['image_ratio'];

		$title_font = sanitize_key( $input['card_title_font'] ?? $current['card_title_font'] ?? $defaults['card_title_font'] );
		$clean['card_title_font'] = in_array( $title_font, array( 'theme', 'serif' ), true ) ? $title_font : $defaults['card_title_font'];

		$positions = array( 'bottom', 'side' );
		$position  = sanitize_key( $input['gallery_thumb_position'] ?? $current['gallery_thumb_position'] ?? $defaults['gallery_thumb_position'] );
		$clean['gallery_thumb_position'] = in_array( $position, $positions, true ) ? $position : $defaults['gallery_thumb_position'];

		$sizes = array( 'thumbnail', 'medium' );
		$size  = sanitize_key( $input['gallery_thumb_size'] ?? $defaults['gallery_thumb_size'] );
		$clean['gallery_thumb_size'] = in_array( $size, $sizes, true ) ? $size : $defaults['gallery_thumb_size'];

		$card_style          = sanitize_key( $input['card_style'] ?? $current['card_style'] ?? $defaults['card_style'] );
		$clean['card_style'] = isset( catazilo_card_styles()[ $card_style ] ) ? $card_style : $defaults['card_style'];

		$single_layouts = array_keys( catazilo_single_layouts() );
		$single_layout  = sanitize_key( $input['single_layout'] ?? $defaults['single_layout'] );
		$clean['single_layout'] = in_array( $single_layout, $single_layouts, true ) ? $single_layout : $defaults['single_layout'];

		$quote_label = sanitize_text_field( $input['quote_label'] ?? '' );
		$clean['quote_label'] = '' !== $quote_label ? $quote_label : $defaults['quote_label'];
		$clean['quote_url']   = esc_url_raw( $input['quote_url'] ?? '' );

		$contact_icons = array( 'phone', 'phone-call', 'mail', 'mail-open', 'map-pin', 'map', 'navigation', 'none' );
		foreach ( array( 'contact_phone_icon', 'contact_email_icon', 'contact_location_icon' ) as $icon_key ) {
			$icon_value = sanitize_key( $input[ $icon_key ] ?? $current[ $icon_key ] ?? $defaults[ $icon_key ] );
			$clean[ $icon_key ] = in_array( $icon_value, $contact_icons, true ) ? $icon_value : $defaults[ $icon_key ];
		}
		$clean['contact_phone']      = sanitize_text_field( $input['contact_phone'] ?? $current['contact_phone'] ?? '' );
		$clean['contact_email']      = sanitize_email( $input['contact_email'] ?? $current['contact_email'] ?? '' );
		$clean['contact_location']   = sanitize_text_field( $input['contact_location'] ?? $current['contact_location'] ?? '' );
		$clean['contact_map_url']    = esc_url_raw( $input['contact_map_url'] ?? $current['contact_map_url'] ?? '' );
		$clean['contact_button_url']= esc_url_raw( $input['contact_button_url'] ?? $current['contact_button_url'] ?? '' );

		$availability_label = sanitize_text_field( $input['availability_label'] ?? '' );
		$clean['availability_label'] = '' !== $availability_label ? $availability_label : $defaults['availability_label'];
		$clean['availability_url']   = esc_url_raw( $input['availability_url'] ?? '' );

		$clean['container_max_width'] = max( 320, min( 2560, absint( $input['container_max_width'] ?? $defaults['container_max_width'] ) ) );

		$color_mode = sanitize_key( $input['brand_color_mode'] ?? $current['brand_color_mode'] ?? 'auto' );
		$clean['brand_color_mode'] = in_array( $color_mode, array( 'auto', 'custom' ), true ) ? $color_mode : 'auto';
		$clean['brand_custom_accent'] = catazilo_sanitize_color( $input['brand_custom_accent'] ?? '', $defaults['brand_custom_accent'] );
		$clean['brand_custom_hover'] = catazilo_sanitize_color( $input['brand_custom_hover'] ?? '', $defaults['brand_custom_hover'] );

        // Keep existing labels if an older settings form submits without these controls.
        foreach ( array( 'collection_label', 'collection_singular', 'vendor_label', 'vendor_singular' ) as $label_key ) {
            $new_label = sanitize_text_field( (string) ( $input[ $label_key ] ?? $current[ $label_key ] ?? $defaults[ $label_key ] ) );
            $clean[ $label_key ] = '' !== trim( $new_label ) ? $new_label : $defaults[ $label_key ];
        }


		$clean['quote_bg']          = catazilo_sanitize_color( $input['quote_bg'] ?? '', $defaults['quote_bg'] );
		$clean['quote_text']        = catazilo_sanitize_color( $input['quote_text'] ?? '', $defaults['quote_text'] );
		$clean['availability_bg']   = catazilo_sanitize_color( $input['availability_bg'] ?? '', $defaults['availability_bg'] );
		$clean['availability_text'] = catazilo_sanitize_color( $input['availability_text'] ?? '', $defaults['availability_text'] );
		$clean['button_radius']     = min( 999, absint( $input['button_radius'] ?? $defaults['button_radius'] ) );

		$clean['btn_bg']            = catazilo_sanitize_color( $input['btn_bg'] ?? '', $defaults['btn_bg'] );
		$clean['btn_text']          = catazilo_sanitize_color( $input['btn_text'] ?? '', $defaults['btn_text'] );
		$clean['btn_hover_bg']      = catazilo_sanitize_color( $input['btn_hover_bg'] ?? '', $defaults['btn_hover_bg'] );
		$clean['btn_hover_text']    = catazilo_sanitize_color( $input['btn_hover_text'] ?? '', $defaults['btn_hover_text'] );
		$clean['btn_padding_top']   = max( 0, min( 80, absint( $input['btn_padding_top'] ?? $defaults['btn_padding_top'] ) ) );
		$clean['btn_padding_right'] = max( 0, min( 80, absint( $input['btn_padding_right'] ?? $defaults['btn_padding_right'] ) ) );
		$clean['btn_padding_bottom']= max( 0, min( 80, absint( $input['btn_padding_bottom'] ?? $defaults['btn_padding_bottom'] ) ) );
		$clean['btn_padding_left']  = max( 0, min( 80, absint( $input['btn_padding_left'] ?? $defaults['btn_padding_left'] ) ) );
		$clean['btn_border_radius'] = min( 999, absint( $input['btn_border_radius'] ?? $defaults['btn_border_radius'] ) );
		$clean['btn_border_color']  = catazilo_sanitize_color( $input['btn_border_color'] ?? '', $defaults['btn_border_color'] );
		$clean['btn_border_width']  = max( 0, min( 20, absint( $input['btn_border_width'] ?? $defaults['btn_border_width'] ) ) );
		$clean['sidebar_background'] = catazilo_sanitize_color( $input['sidebar_background'] ?? '', $defaults['sidebar_background'] );
		$clean['sidebar_scrollbar']  = catazilo_sanitize_color( $input['sidebar_scrollbar'] ?? '', $defaults['sidebar_scrollbar'] );

		// Filter sidebar. An empty prefix is a valid value and is stored as
		// an empty string; it is never replaced by a default such as "Shop By".
		if ( array_key_exists( 'filter_heading_prefix', $input ) ) {
			$clean['filter_heading_prefix'] = mb_substr( trim( sanitize_text_field( (string) $input['filter_heading_prefix'] ) ), 0, 60 );
		} else {
			$clean['filter_heading_prefix'] = (string) ( $current['filter_heading_prefix'] ?? '' );
		}
		$clean['filter_visible_count'] = max( 1, min( 50, absint( $input['filter_visible_count'] ?? $current['filter_visible_count'] ?? $defaults['filter_visible_count'] ) ) );
		$filter_order                  = sanitize_key( $input['filter_sort_order'] ?? $current['filter_sort_order'] ?? 'asc' );
		$clean['filter_sort_order']    = in_array( $filter_order, array( 'asc', 'desc' ), true ) ? $filter_order : 'asc';
		$initial_group                 = sanitize_key( $input['filter_initial_group'] ?? $current['filter_initial_group'] ?? 'none' );
		$clean['filter_initial_group'] = in_array( $initial_group, array( 'none', 'first' ), true ) ? $initial_group : 'none';
		$clean['filter_sticky_offset'] = max( 0, min( 400, absint( $input['filter_sticky_offset'] ?? $current['filter_sticky_offset'] ?? 0 ) ) );
		$clean['hub_max_width']        = max( 320, min( 2560, absint( $input['hub_max_width'] ?? $current['hub_max_width'] ?? $defaults['hub_max_width'] ) ) );
		$flags = array(
			'show_card_excerpt',
			'show_card_category',
			'show_card_brand',
			'show_pagination',
			'filter_view_more',
			'show_gallery',
			'enable_lightbox',
			'enable_zoom',
			'show_short_description',
			'show_categories',
			'show_vendor',
			'show_collection',
			'show_tags',
			'show_attributes',
			'show_breadcrumbs',
			'show_related',
			'show_category_image',
			'show_category_description',
			'show_subcategories',
			'enable_css',
			'enable_js',
			'debug_log',
			'delete_data_on_uninstall',
			'sitemap_products_enabled',
			'sitemap_categories_enabled',
		);

		foreach ( $flags as $flag ) {
			$clean[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		$sitemap_slugs = array(
			'sitemap_products_slug'   => array( 'fallback' => 'product-sitemap', 'name' => Sitemap_Manager::PRODUCTS ),
			'sitemap_categories_slug' => array( 'fallback' => 'product-cat', 'name' => Sitemap_Manager::CATEGORIES ),
		);
		$used_slugs = array();
		foreach ( $sitemap_slugs as $key => $meta ) {
			$raw  = array_key_exists( $key, $input ) ? (string) $input[ $key ] : (string) ( $current[ $key ] ?? $meta['fallback'] );
			$slug = catazilo_sanitize_sitemap_slug( $raw, $meta['fallback'] );
			if ( in_array( $slug, $used_slugs, true ) ) {
				add_settings_error(
					'catazilo_settings',
					'catazilo_' . $key . '_dup',
					__( 'Each sitemap filename must be unique. The previous value was kept for the duplicate.', 'catazilo' )
				);
				$slug = catazilo_sanitize_sitemap_slug( (string) ( $current[ $key ] ?? $meta['fallback'] ), $meta['fallback'] );
			}
			$old_slug = catazilo_sanitize_sitemap_slug( (string) ( $current[ $key ] ?? $meta['fallback'] ), $meta['fallback'] );
			if ( $old_slug !== $slug ) {
				Sitemap_Manager::remember_prefix( $meta['name'], $old_slug, $slug );
			}
			$clean[ $key ] = $slug;
			$used_slugs[]  = $slug;
		}

		// Drop removed tags/brands sitemap settings if still present in the option.
		foreach ( array( 'sitemap_tags_enabled', 'sitemap_tags_slug', 'sitemap_tags_archives', 'sitemap_brands_enabled', 'sitemap_brands_slug', 'sitemap_brands_archives', 'brand_base' ) as $removed_key ) {
			unset( $clean[ $removed_key ] );
		}

		$old = array();
		if ( $clean['archive_base'] !== $current_bases['archive'] ) {
			$old['archive'] = $current_bases['archive'];
		}
		if ( $clean['single_base'] !== $current_bases['product'] ) {
			$old['single'] = $current_bases['product'];
		}
		if ( $old ) {
			Url_Router::remember( $old );
		}

		$sitemap_changed = false;
		foreach ( array_merge( array_keys( $sitemap_slugs ), array( 'sitemap_products_enabled', 'sitemap_categories_enabled' ) ) as $sk ) {
			if ( (string) ( $clean[ $sk ] ?? '' ) !== (string) ( $current[ $sk ] ?? '' ) ) {
				$sitemap_changed = true;
				break;
			}
		}

		if ( $old || $clean['category_base'] !== $current['category_base'] || $clean['tag_base'] !== $current['tag_base'] || $sitemap_changed ) {
			update_option( 'catazilo_flush_rewrites', 1, false );
			Sitemap_Manager::clear_caches();
		}

		return $clean;
	}
}
