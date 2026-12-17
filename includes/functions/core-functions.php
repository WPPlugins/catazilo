<?php
/**
 * Shared helper functions.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default plugin settings.
 *
 * @return array<string, mixed>
 */
function catazilo_default_settings() {
	$defaults = array(
		'archive_base'             => 'products',
		'single_base'              => 'product',
		'category_base'            => 'product-category',
		'tag_base'                 => 'product-tag',
		'archive_title'            => __( 'Products', 'catazilo' ),
		'products_per_page'        => 12,
		'columns_desktop'          => 4,
		'container_max_width'    => 1280,
		'columns_tablet'           => 2,
		'columns_mobile'           => 1,
		'default_sort'             => 'date_desc',
		'image_ratio'              => 'square',
		'card_title_font'          => 'theme',
		'show_card_excerpt'        => 1,
		'show_card_category'       => 1,
		'show_pagination'          => 1,
		'show_gallery'             => 1,
		'enable_lightbox'          => 1,
		'enable_zoom'              => 0,
		'show_short_description'   => 1,
		'show_categories'          => 1,
		'show_vendor'              => 1,
		'show_collection'          => 1,
		'show_tags'                => 1,
		'card_style'               => 'minimal',
		'show_card_brand'          => 0,
		'single_layout'            => 'split',
		'quote_label'              => __( 'Call for quote', 'catazilo' ),
		'quote_url'                => '',
		'contact_phone_icon'       => 'phone',
		'contact_email_icon'       => 'mail',
		'contact_location_icon'    => 'map-pin',
		'contact_phone'            => '',
		'contact_email'            => '',
		'contact_location'         => '',
		'contact_map_url'          => '',
		'contact_button_url'       => '',
		'availability_label'       => __( 'Check availability', 'catazilo' ),
		'availability_url'         => '',
		'brand_color_mode'         => 'auto',
		// Neutral, site-independent defaults.
		'collection_label'         => __( 'Categories', 'catazilo' ),
		'collection_singular'      => __( 'Category', 'catazilo' ),
		'vendor_label'             => __( 'Brands', 'catazilo' ),
		'vendor_singular'          => __( 'Brand', 'catazilo' ),
		'brand_custom_accent'      => '#2563EB',
		'brand_custom_hover'       => '#1D4ED8',
		'quote_bg'                 => '',
		'quote_text'               => '',
		'availability_bg'          => '#ffffff',
		'availability_text'        => '#1c1c1c',
		'button_radius'            => 999,
		// Empty button colors follow the detected/custom accent.
		'btn_bg'                   => '',
		'btn_text'                 => '',
		'btn_hover_bg'             => '',
		'btn_hover_text'           => '',
		'btn_padding_top'          => 12,
		'btn_padding_right'        => 20,
		'btn_padding_bottom'       => 12,
		'btn_padding_left'         => 20,
		'btn_border_radius'        => 30,
		'btn_border_color'         => '',
		'btn_border_width'         => 0,
		'sidebar_background'       => '#FFFFFF',
		'sidebar_scrollbar'        => '#94A3B8',
		// Filter sidebar. An empty heading prefix is valid and shows only the group name.
		'filter_heading_prefix'    => '',
		'filter_view_more'         => 1,
		'filter_visible_count'     => 5,
		'filter_initial_group'     => 'none',
		'filter_sort_order'        => 'asc',
		'filter_sticky_offset'     => 0,
		// [catazilo] shortcode container default.
		'hub_max_width'            => 1280,
		'show_attributes'          => 1,
		'show_breadcrumbs'         => 1,
		'show_related'             => 1,
		'related_count'            => 4,
		'show_category_image'      => 1,
		'show_category_description'=> 1,
		'show_subcategories'       => 1,
		'category_columns'         => 3,
		'gallery_thumb_position'   => 'bottom',
		'gallery_thumb_size'       => 'thumbnail',
		'placeholder_id'           => 0,
		'enable_css'               => 1,
		'enable_js'                => 1,
		'debug_log'                => 0,
		'delete_data_on_uninstall' => 0,
		// SEO sitemap settings. Filenames control live routes.
		'sitemap_products_enabled'   => 1,
		'sitemap_products_slug'      => 'product-sitemap',
		'sitemap_categories_enabled' => 1,
		'sitemap_categories_slug'    => 'product-cat',
	);

	/**
	 * Filters the default plugin settings before they are merged with saved values.
	 *
	 * @param array<string, mixed> $defaults Default settings.
	 */
	return apply_filters( 'catazilo_settings_defaults', $defaults );
}

/**
 * Saved settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function catazilo_get_settings() {
	$saved = get_option( 'catazilo_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	return wp_parse_args( $saved, catazilo_default_settings() );
}

/**
 * Whether a boolean setting is enabled.
 *
 * @param string $key Setting key.
 * @return bool
 */
function catazilo_flag( $key ) {
	$settings = catazilo_get_settings();
	return ! empty( $settings[ $key ] );
}

/**
 * Permalink bases used on the public site.
 *
 * @return array<string, string>
 */
function catazilo_public_bases() {
	$settings = catazilo_get_settings();
	$defaults = catazilo_default_settings();
	return array(
		'archive'  => catazilo_sanitize_base( $settings['archive_base'] ?? '', $defaults['archive_base'] ),
		'product'  => catazilo_sanitize_base( $settings['single_base'] ?? '', $defaults['single_base'] ),
		'category' => $settings['category_base'],
		'tag'      => $settings['tag_base'],
	);
}

/**
 * Path and query of the current request for catalog redirects and filters.
 *
 * Trust boundary: $_SERVER['REQUEST_URI'] is attacker-controlled. This helper
 * never returns a scheme or host (blocks open redirects), strips null bytes and
 * CR/LF (header injection), allowlists RFC 3986 URL characters, and rebuilds
 * path + query via wp_parse_url so subdirectory installs keep valid permalinks.
 * sanitize_text_field() is intentionally not used on the full URI — it would
 * alter percent-encoding and break non-ASCII permalinks.
 *
 * @return string Always starts with "/". Never includes scheme or authority.
 */
function catazilo_request_uri() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
		return '/';
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated and reconstructed below; not echoed raw.
	$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
	if ( '' === $uri || str_contains( $uri, "\0" ) || preg_match( '/[\r\n]/', $uri ) ) {
		return '/';
	}
	// Reject absolute or protocol-relative URLs smuggled into REQUEST_URI.
	if ( preg_match( '#^(?:[a-z][a-z0-9+.-]*:)?//#i', $uri ) || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $uri ) ) {
		return '/';
	}
	$uri = (string) preg_replace( '#[^A-Za-z0-9\-._~!$&\'()*+,;=:@/?%\[\]]#', '', $uri );
	$uri = '/' . ltrim( $uri, '/' );
	// Force path-only parsing: prepend a fixed origin so //host forms cannot win.
	$parts = wp_parse_url( 'https://catazilo.invalid' . $uri );
	if ( ! is_array( $parts ) ) {
		return '/';
	}
	$path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
	if ( '' === $path || '/' !== $path[0] ) {
		$path = '/' . ltrim( $path, '/' );
	}
	$query = isset( $parts['query'] ) && is_string( $parts['query'] ) && '' !== $parts['query']
		? '?' . $parts['query']
		: '';
	return $path . $query;
}

/**
 * Path of the current request (no query string), from catazilo_request_uri().
 *
 * @return string
 */
function catazilo_request_path() {
	return (string) wp_parse_url( catazilo_request_uri(), PHP_URL_PATH );
}

/**
 * Absolute address of the current request on this site.
 *
 * The scheme and host come from the site address, never from the request
 * headers, and the request path is used as is, so installations in a
 * subdirectory keep a single copy of that directory.
 *
 * @return string
 */
function catazilo_current_url() {
	$home   = wp_parse_url( home_url( '/' ) );
	$origin = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' );
	return esc_url_raw( $origin . catazilo_request_uri() );
}

/**
 * Write a debug line when debug logging is explicitly enabled.
 *
 * @param mixed $message Message to log.
 * @return void
 */
function catazilo_log( $message ) {
	if ( ! catazilo_flag( 'debug_log' ) ) {
		return;
	}

	if ( is_array( $message ) || is_object( $message ) ) {
		$message = wp_json_encode( $message );
	}

	error_log( '[Catazilo] ' . (string) $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

/**
 * Sanitize a list of attachment IDs and drop duplicates.
 *
 * @param mixed $value Raw value.
 * @return int[]
 */
function catazilo_sanitize_id_list( $value ) {
	if ( is_string( $value ) ) {
		$value = preg_split( '/[\s,]+/', $value );
	}

	if ( ! is_array( $value ) ) {
		return array();
	}

	$clean = array();
	foreach ( $value as $item ) {
		$id = absint( $item );
		if ( ! $id || in_array( $id, $clean, true ) ) {
			continue;
		}
		$clean[] = $id;
	}

	return $clean;
}

/**
 * Sanitize gallery attachment IDs. Attachments are never deleted.
 *
 * @param mixed $value Raw value.
 * @return int[]
 */
function catazilo_sanitize_gallery_ids( $value ) {
	$ids = catazilo_sanitize_id_list( $value );
	$clean = array();

	foreach ( $ids as $id ) {
		if ( 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
			continue;
		}
		$clean[] = $id;
	}

	return $clean;
}

/**
 * Ordered gallery attachment IDs for a product.
 *
 * @param int $product_id Product ID.
 * @return int[]
 */
function catazilo_get_gallery_ids( $product_id ) {
	$product_id = absint( $product_id );
	$stored     = get_post_meta( $product_id, catazilo_meta_key( 'gallery_ids' ), true );
	$ids        = catazilo_sanitize_gallery_ids( $stored );

	/**
	 * Filters gallery attachment IDs before they are displayed or exported.
	 *
	 * @param int[] $ids        Attachment IDs.
	 * @param int   $product_id Product ID.
	 */
	$filtered = apply_filters( 'catazilo_product_gallery_ids', $ids, $product_id );

	return catazilo_sanitize_gallery_ids( $filtered );
}

/**
 * Slides shown in the frontend gallery: featured image, then gallery images.
 *
 * @param int $product_id Product ID.
 * @return int[]
 */
function catazilo_get_slide_ids( $product_id ) {
	$product_id = absint( $product_id );
	$featured   = (int) get_post_thumbnail_id( $product_id );
	if ( $featured && ! wp_attachment_is_image( $featured ) ) {
		$featured = 0;
	}
	$gallery = catazilo_unique_image_ids( catazilo_get_gallery_ids( $product_id ), $featured );
	return array_values( array_merge( $featured ? array( $featured ) : array(), $gallery ) );
}

/**
 * Placeholder image URL.
 *
 * @return string
 */
function catazilo_placeholder_url() {
	$settings = catazilo_get_settings();
	$id       = absint( $settings['placeholder_id'] );

	if ( $id && wp_attachment_is_image( $id ) ) {
		$url = wp_get_attachment_image_url( $id, 'large' );
		if ( $url ) {
			return $url;
		}
	}

	$url = CATAZILO_URL . 'assets/images/placeholder.svg';

	/**
	 * Filters the placeholder image URL used when a product has no images.
	 *
	 * @param string $url Placeholder URL.
	 */
	return (string) apply_filters( 'catazilo_placeholder_url', $url );
}

/**
 * Whitelisted catalog sort keys.
 *
 * @return string[]
 */
function catazilo_sort_options() {
	return array(
		'date_desc'  => __( 'Newest first', 'catazilo' ),
		'date_asc'   => __( 'Oldest first', 'catazilo' ),
		'title_asc'  => __( 'Name A–Z', 'catazilo' ),
		'title_desc' => __( 'Name Z–A', 'catazilo' ),
		'menu_order' => __( 'Menu order', 'catazilo' ),
	);
}

/**
 * Convert a sort key into WP_Query order arguments.
 *
 * @param string $sort Sort key.
 * @return array{orderby: string, order: string}
 */
function catazilo_sort_query_args( $sort ) {
	// Every order ends with the post ID. Without a unique tie-breaker MySQL may
	// return rows with equal dates/titles in a different order for each LIMIT
	// page, so one product can appear on two pages while another never shows.
	switch ( $sort ) {
		case 'date_asc':
			$orderby = array( 'date' => 'ASC', 'ID' => 'ASC' );
			break;
		case 'title_asc':
			$orderby = array( 'title' => 'ASC', 'ID' => 'ASC' );
			break;
		case 'title_desc':
			$orderby = array( 'title' => 'DESC', 'ID' => 'DESC' );
			break;
		case 'menu_order':
			$orderby = array( 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' );
			break;
		case 'date_desc':
		default:
			$orderby = array( 'date' => 'DESC', 'ID' => 'DESC' );
			break;
	}
	return array(
		'orderby' => $orderby,
		'order'   => 'DESC' === reset( $orderby ) ? 'DESC' : 'ASC',
	);
}

/**
 * Whether a saved button color is an explicit choice (empty means "follow the accent").
 *
 * @param string $key   Setting key.
 * @param mixed  $value Saved value.
 * @return bool
 */
function catazilo_is_explicit_color( $key, $value ) {
	unset( $key );
	return (bool) sanitize_hex_color( (string) $value );
}

/**
 * Short-lived cross-request lock. add_option() is an atomic INSERT on the
 * unique option_name key, so two simultaneous requests cannot both acquire it.
 *
 * @param string $name    Lock name.
 * @param int    $timeout Seconds after which a stale lock is reclaimed.
 * @return bool True when acquired.
 */
function catazilo_acquire_lock( $name, $timeout = 120 ) {
	$key = 'catazilo_lock_' . sanitize_key( $name );
	if ( add_option( $key, time(), '', false ) ) {
		return true;
	}
	$started = (int) get_option( $key );
	if ( $started && $started < time() - $timeout ) {
		delete_option( $key );
		return add_option( $key, time(), '', false );
	}
	return false;
}

/**
 * Release a lock taken with catazilo_acquire_lock().
 *
 * @param string $name Lock name.
 * @return void
 */
function catazilo_release_lock( $name ) {
	delete_option( 'catazilo_lock_' . sanitize_key( $name ) );
}

/**
 * Normalize an image URL for duplicate comparison: no query/fragment, no
 * scheme, no WordPress size suffix (-300x200) or "-scaled" marker.
 *
 * @param string $url Image URL.
 * @return string
 */
function catazilo_normalize_image_url( $url ) {
	$url = strtolower( trim( (string) $url ) );
	if ( '' === $url ) {
		return '';
	}
	$url = preg_replace( '/[?#].*$/', '', $url );
	$url = preg_replace( '#^https?://#', '//', $url );
	return (string) preg_replace( '/(?:-\d+x\d+|-scaled)(\.[a-z0-9]+)$/', '$1', $url );
}

/**
 * Find an existing Media Library image for a URL without downloading it again.
 *
 * Checks the exact URL, the original (unsized/unscaled) upload URL, and images
 * previously side-loaded from the same remote address.
 *
 * @param string $url Image URL.
 * @return int Attachment ID or 0.
 */
function catazilo_find_attachment_by_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return 0;
	}
	$id = attachment_url_to_postid( $url );
	if ( ! $id ) {
		$original = preg_replace( '/(?:-\d+x\d+|-scaled)(\.[a-zA-Z0-9]+)(\?.*)?$/', '$1', $url );
		if ( $original && $original !== $url ) {
			$id = attachment_url_to_postid( $original );
		}
	}
	if ( ! $id ) {
		$found = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'meta_key'         => '_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Set by media_sideload_image(); finds an image already imported from this URL (1 result).
				'meta_value'       => esc_url_raw( $url ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same lookup.
			)
		);
		$id = $found ? (int) $found[0] : 0;
	}
	return ( $id && wp_attachment_is_image( $id ) ) ? (int) $id : 0;
}

/**
 * Remove the featured image and repeated attachments from a gallery list.
 *
 * Duplicate detection compares attachment IDs, normalized URLs and attached
 * file paths, so two Media Library records for one file count once. Nothing is
 * deleted from the Media Library.
 *
 * @param int[] $ids         Gallery attachment IDs.
 * @param int   $featured_id Featured image ID, 0 for none.
 * @return int[]
 */
function catazilo_unique_image_ids( $ids, $featured_id = 0 ) {
	$featured_id = absint( $featured_id );
	$candidates  = array_merge( $featured_id ? array( $featured_id ) : array(), (array) $ids );
	$unique      = array();
	$seen        = array();
	foreach ( $candidates as $id ) {
		$id = absint( $id );
		if ( ! $id || isset( $seen[ 'id:' . $id ] ) || ! wp_attachment_is_image( $id ) ) {
			continue;
		}
		$keys = array( 'id:' . $id );
		$url  = catazilo_normalize_image_url( (string) wp_get_attachment_url( $id ) );
		if ( '' !== $url ) {
			$keys[] = 'url:' . $url;
		}
		$file = (string) get_attached_file( $id, true );
		if ( '' !== $file ) {
			$keys[] = 'file:' . strtolower( wp_normalize_path( preg_replace( '/-scaled(\.[a-zA-Z0-9]+)$/', '$1', $file ) ) );
		}
		$duplicate = false;
		foreach ( $keys as $key ) {
			if ( isset( $seen[ $key ] ) ) {
				$duplicate = true;
				break;
			}
		}
		foreach ( $keys as $key ) {
			$seen[ $key ] = true;
		}
		if ( ! $duplicate ) {
			$unique[] = $id;
		}
	}
	if ( $featured_id && isset( $unique[0] ) && $unique[0] === $featured_id ) {
		array_shift( $unique );
	}
	return $unique;
}

/**
 * Sanitize a public permalink base.
 *
 * @param string $slug     Raw slug.
 * @param string $fallback Fallback slug.
 * @return string
 */
function catazilo_sanitize_base( $slug, $fallback ) {
	$slug = sanitize_title( (string) $slug );
	if ( '' === $slug ) {
		return $fallback;
	}

	$reserved = array( 'wp-admin', 'wp-content', 'wp-includes', 'feed', 'embed', 'admin', 'page' );
	if ( in_array( $slug, $reserved, true ) ) {
		return $fallback;
	}

	return $slug;
}

/**
 * Sanitize a sitemap filename stem (no .xml).
 *
 * @param string $slug     Raw value (may include .xml).
 * @param string $fallback Fallback stem.
 * @return string
 */
function catazilo_sanitize_sitemap_slug( $slug, $fallback ) {
	$slug = strtolower( trim( (string) $slug ) );
	$slug = preg_replace( '/\.xml$/i', '', $slug );
	$slug = sanitize_title( (string) $slug );
	if ( '' === $slug || in_array( $slug, catazilo_reserved_bases(), true ) ) {
		return catazilo_sanitize_base( $fallback, 'products' );
	}
	return $slug;
}

/**
 * Slugs that WordPress itself routes and that the archive or single product
 * slug must not take.
 *
 * @return string[]
 */
function catazilo_reserved_bases() {
	return array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'embed', 'admin', 'page', 'comments', 'search', 'author', 'attachment', 'trackback', 'category', 'tag', 'type', 'sitemap', 'login', 'xmlrpc' );
}

/**
 * Products-per-page value after filters and limits.
 *
 * @param int $limit Requested limit. Zero uses the saved setting.
 * @return int
 */
function catazilo_products_per_page( $limit = 0 ) {
	$settings = catazilo_get_settings();
	$value    = $limit > 0 ? $limit : (int) $settings['products_per_page'];

	/**
	 * Filters the number of products requested for a catalog query.
	 *
	 * @param int $value Requested limit.
	 */
	$value = (int) apply_filters( 'catazilo_products_per_page', $value );

	return max( 1, min( 100, $value ) );
}

/**
 * Inline CSS variables for a product grid.
 *
 * @param int $columns Desktop columns. Zero uses the saved setting.
 * @return string
 */
function catazilo_grid_style( $columns = 0 ) {
	$settings = catazilo_get_settings();
	$desktop  = $columns > 0 ? $columns : (int) $settings['columns_desktop'];
	$desktop  = max( 1, min( 6, $desktop ) );
	$tablet   = max( 1, min( $desktop, (int) $settings['columns_tablet'] ) );
	$mobile   = max( 1, min( $tablet, (int) $settings['columns_mobile'] ) );

	// --catazilo-cols is a maximum. The stylesheet drops columns automatically
	// whenever the actual container (not the viewport) is too narrow for cards
	// of a readable minimum width, e.g. next to a theme sidebar.
	return sprintf(
		'--catazilo-cols:%1$d;--catazilo-cols-tablet:%2$d;--catazilo-cols-mobile:%3$d;',
		$desktop,
		$tablet,
		$mobile
	);
}

/**
 * Sizes attribute that matches the configured grid.
 *
 * @param int $columns Desktop column count.
 * @return string
 */
function catazilo_image_sizes_attr( $columns = 0 ) {
	$settings  = catazilo_get_settings();
	$desktop   = $columns > 0 ? $columns : (int) $settings['columns_desktop'];
	$desktop   = max( 1, min( 6, $desktop ) );
	$container = max( 320, min( 2560, absint( $settings['container_max_width'] ) ) );
	$card      = (int) ceil( $container / $desktop );

	return sprintf( '(max-width: 560px) 92vw, (max-width: 960px) 46vw, %dpx', $card );
}

/**
 * Whether an SEO plugin is likely managing schema and canonical tags.
 *
 * @return bool
 */
function catazilo_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' )
		|| defined( 'RANK_MATH_VERSION' )
		|| defined( 'AIOSEO_VERSION' )
		|| defined( 'SEOPRESS_VERSION' );
}

/**
 * Deepest assigned product category, used for breadcrumbs.
 *
 * @param int $product_id Product ID.
 * @return WP_Term|null
 */
function catazilo_primary_category( $product_id ) {
	$terms = get_the_terms( $product_id, catazilo_taxonomy( 'category' ) );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}

	usort(
		$terms,
		static function ( $a, $b ) {
			$depth_a = count( get_ancestors( $a->term_id, catazilo_taxonomy( 'category' ), 'taxonomy' ) );
			$depth_b = count( get_ancestors( $b->term_id, catazilo_taxonomy( 'category' ), 'taxonomy' ) );
			return $depth_b <=> $depth_a;
		}
	);

	return $terms[0];
}

/**
 * Locate and include a plugin template.
 *
 * @param string               $template Template path relative to templates/.
 * @param array<string, mixed> $args     Template arguments.
 * @return void
 */
function catazilo_get_template( $template, $args = array() ) {
	Catazilo\Template_Engine::render( $template, $args );
}

/**
 * Turn character entities (&eacute;, &nbsp;, &#8243; …) back into the
 * characters that were typed.
 *
 * Markup-significant entities are never decoded: &lt;, &gt; and &amp; in any
 * spelling (named, decimal or hexadecimal) stay encoded, so text that shows a
 * tag, such as "&lt;script&gt;", can never turn into real markup here.
 *
 * @param string $html Stored HTML.
 * @return string
 */
function catazilo_decode_rich_text( $html ) {
	$html = (string) $html;
	if ( '' === $html || false === strpos( $html, '&' ) ) {
		return $html;
	}
	$keep = array(
		'lt'  => "\x01CZLT\x01",
		'gt'  => "\x01CZGT\x01",
		'amp' => "\x01CZAMP\x01",
	);
	$html = str_replace( array_values( $keep ), '', $html );
	$html = (string) preg_replace_callback(
		'/&(?:(lt|gt|amp)|#0*(60|62|38)|#x0*(3c|3e|26));/i',
		static function ( $m ) use ( $keep ) {
			$map = array(
				'60' => 'lt',
				'62' => 'gt',
				'38' => 'amp',
				'3c' => 'lt',
				'3e' => 'gt',
				'26' => 'amp',
			);
			if ( ! empty( $m[1] ) ) {
				return $keep[ strtolower( $m[1] ) ];
			}
			$code = ! empty( $m[2] ) ? $m[2] : strtolower( $m[3] );
			return $keep[ $map[ $code ] ];
		},
		$html
	);
	$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return str_replace( array_values( $keep ), array( '&lt;', '&gt;', '&amp;' ), $html );
}

/**
 * Product description HTML for display: stored content reduced to the post
 * allowlist (wp_kses_post: headings, lists, links, images, tables and their
 * cells, inline formatting), then run through the_content so blocks,
 * shortcodes and embeds work as in any post. Scripts, style elements, event
 * attributes and iframes are removed. Tables are wrapped for horizontal
 * scrolling.
 *
 * @param string $content Stored post_content.
 * @return string
 */
function catazilo_description_html( $content ) {
	$content = wp_kses_post( catazilo_decode_rich_text( (string) $content ) );
	if ( '' === trim( $content ) ) {
		return '';
	}
	return catazilo_wrap_description_tables( apply_filters( 'the_content', $content ) );
}

/**
 * Description HTML with the original characters and allowed formatting.
 *
 * @param string $html Stored description.
 * @return string
 */
function catazilo_format_rich_text( $html ) {
	$html = catazilo_decode_rich_text( $html );
	if ( '' === trim( $html ) ) {
		return '';
	}
	return wp_kses_post( wpautop( $html ) );
}

/**
 * Allowed SVG tags for plugin-authored icons and layout previews.
 *
 * @return array<string, array<string, bool>>
 */
function catazilo_kses_allowed_svg() {
	$attrs = array(
		'class'               => true,
		'id'                  => true,
		'fill'                => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'opacity'             => true,
		'transform'           => true,
		'aria-hidden'         => true,
		'focusable'           => true,
		'role'                => true,
	);
	return array(
		'svg'      => array_merge(
			$attrs,
			array(
				'xmlns'               => true,
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'preserveaspectratio' => true,
			)
		),
		'path'     => array_merge( $attrs, array( 'd' => true ) ),
		'rect'     => array_merge( $attrs, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
		'circle'   => array_merge( $attrs, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
		'g'        => $attrs,
		'line'     => array_merge( $attrs, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) ),
		'polyline' => array_merge( $attrs, array( 'points' => true ) ),
		'polygon'  => array_merge( $attrs, array( 'points' => true ) ),
	);
}

/**
 * Strip unsafe markup from plugin SVG fragments while keeping icons renderable.
 *
 * @param string $svg SVG markup from a fixed plugin constant or builder.
 * @return string
 */
function catazilo_kses_svg( $svg ) {
	return wp_kses( (string) $svg, catazilo_kses_allowed_svg() );
}

/**
 * Allowed HTML for composed Catazilo UI (gallery, summary, filters, password form).
 *
 * Extends the post allowlist with form controls and SVG used by catalog templates.
 * Data attributes are listed explicitly (no open-ended injection surface).
 *
 * @param string $context Optional context: ui|password|filter.
 * @return array<string, array<string, bool>>
 */
function catazilo_kses_allowed_html( $context = 'ui' ) {
	$allowed = wp_kses_allowed_html( 'post' );
	$svg     = catazilo_kses_allowed_svg();
	foreach ( $svg as $tag => $attrs ) {
		$allowed[ $tag ] = isset( $allowed[ $tag ] ) ? array_merge( $allowed[ $tag ], $attrs ) : $attrs;
	}

	$data = array(
		'data-catazilo-fallback' => true,
		'data-catazilo-lightbox' => true,
		'data-catazilo-tabs'     => true,
		'data-label'             => true,
		'data-reset-url'         => true,
		'data-panel'             => true,
		'data-key'               => true,
		'data-group'             => true,
		'data-extra'             => true,
		'data-single'            => true,
		'data-more'              => true,
		'data-less'              => true,
		'data-template-one'      => true,
		'data-template-many'     => true,
		'aria-controls'          => true,
		'aria-expanded'          => true,
		'aria-selected'          => true,
		'aria-hidden'            => true,
		'aria-label'             => true,
		'aria-labelledby'        => true,
		'aria-describedby'       => true,
		'aria-haspopup'          => true,
		'aria-roledescription'   => true,
		'role'                   => true,
		'tabindex'               => true,
		'hidden'                 => true,
		'fetchpriority'          => true,
		'decoding'               => true,
		'loading'                => true,
		'sizes'                  => true,
		'srcset'                 => true,
	);

	foreach ( array( 'div', 'section', 'article', 'header', 'aside', 'nav', 'span', 'button', 'a', 'img', 'ul', 'li', 'label', 'p', 'h1', 'h2', 'h3', 'strong', 'form' ) as $tag ) {
		$allowed[ $tag ] = isset( $allowed[ $tag ] ) ? array_merge( $allowed[ $tag ], $data ) : $data;
	}

	$allowed['form'] = array_merge(
		$allowed['form'] ?? array(),
		array(
			'action'       => true,
			'method'       => true,
			'class'        => true,
			'id'           => true,
			'role'         => true,
			'novalidate'   => true,
			'autocomplete' => true,
		)
	);
	$allowed['input'] = array(
		'type'         => true,
		'name'         => true,
		'value'        => true,
		'id'           => true,
		'class'        => true,
		'placeholder'  => true,
		'autocomplete' => true,
		'checked'      => true,
		'disabled'     => true,
		'readonly'     => true,
		'required'     => true,
		'min'          => true,
		'max'          => true,
		'step'         => true,
		'size'         => true,
		'maxlength'    => true,
		'aria-label'   => true,
		'aria-describedby' => true,
		'tabindex'     => true,
	);
	$allowed['button'] = array_merge(
		$allowed['button'] ?? array(),
		array(
			'type'           => true,
			'name'           => true,
			'value'          => true,
			'disabled'       => true,
			'aria-controls'  => true,
			'aria-expanded'  => true,
			'aria-selected'  => true,
			'aria-label'     => true,
			'aria-haspopup'  => true,
			'aria-hidden'    => true,
			'tabindex'       => true,
			'data-label'     => true,
			'data-reset-url' => true,
			'data-key'       => true,
		)
	);
	$allowed['label'] = array_merge(
		$allowed['label'] ?? array(),
		array(
			'for'   => true,
			'class' => true,
			'id'    => true,
		)
	);

	/**
	 * Filters the HTML allowlist used when printing composed Catazilo UI.
	 *
	 * @param array<string, array<string, bool>> $allowed Allowed tags.
	 * @param string                             $context Context key.
	 */
	return apply_filters( 'catazilo_kses_allowed_html', $allowed, $context );
}

/**
 * Allowlist composed catalog HTML at the final output boundary.
 *
 * @param string $html    HTML fragment.
 * @param string $context Allowlist context.
 * @return string
 */
function catazilo_kses_ui( $html, $context = 'ui' ) {
	return wp_kses( (string) $html, catazilo_kses_allowed_html( $context ) );
}

/**
 * Render a template into a string.
 *
 * @param string               $template Template path relative to templates/.
 * @param array<string, mixed> $args     Template arguments.
 * @return string
 */
function catazilo_get_template_html( $template, $args = array() ) {
	ob_start();
	catazilo_get_template( $template, $args );
	return (string) ob_get_clean();
}

/**
 * Register frontend assets. Call before enqueueing on late hooks such as shortcodes.
 *
 * @return void
 */
function catazilo_register_frontend_assets() {
	wp_register_style(
		'catazilo-frontend',
		CATAZILO_URL . 'assets/css/frontend.css',
		array(),
		CATAZILO_VERSION
	);

	wp_register_style(
		'catazilo-gallery',
		CATAZILO_URL . 'assets/css/gallery.css',
		array( 'catazilo-frontend' ),
		CATAZILO_VERSION
	);

	wp_register_script( 'catazilo-theme-colors', CATAZILO_URL . 'assets/js/theme-colors.js', array(), CATAZILO_VERSION, true );

	wp_register_script(
		'catazilo-gallery',
		CATAZILO_URL . 'assets/js/gallery-frontend.js',
		array(),
		CATAZILO_VERSION,
		true
	);

	wp_register_script(
		'catazilo-filters',
		CATAZILO_URL . 'assets/js/filter-sidebar.js',
		array(),
		CATAZILO_VERSION,
		true
	);

	wp_register_script(
		'catazilo-quickview',
		CATAZILO_URL . 'assets/js/quickview.js',
		array(),
		CATAZILO_VERSION,
		true
	);
}

/**
 * Load the quick view dialog once for product cards.
 *
 * @return void
 */
function catazilo_enqueue_quickview() {
	static $ready = false;
	catazilo_register_frontend_assets();
	if ( catazilo_flag( 'enable_css' ) ) {
		wp_enqueue_style( 'catazilo-frontend' );
	}
	if ( catazilo_flag( 'enable_js' ) ) {
		wp_enqueue_script( 'catazilo-quickview' );
	}
	if ( $ready ) {
		return;
	}
	$ready = true;
	add_action(
		'wp_footer',
		static function () {
			echo '<dialog id="catazilo-quickview" class="catazilo-modal" aria-labelledby="catazilo-quickview-title"><button type="button" class="catazilo-modal-close" data-catazilo-close aria-label="' . esc_attr__( 'Close', 'catazilo' ) . '">&times;</button><div class="catazilo-modal-body"></div></dialog>';
		}
	);
}

/**
 * Site-specific, presentation-only taxonomy label (never changes taxonomy keys/URLs).
 *
 * @param string $kind One of collection, collection_singular, brand, brand_singular.
 * @return string
 */
function catazilo_catalog_label( $kind ) {
	$defaults = catazilo_default_settings();
	$keys     = array(
		'collection'          => 'collection_label',
		'collection_singular' => 'collection_singular',
		'vendor'              => 'vendor_label',
		'vendor_singular'     => 'vendor_singular',
	);
	if ( ! isset( $keys[ $kind ] ) ) {
		return '';
	}
	$key      = $keys[ $kind ];
	$settings = catazilo_get_settings();
	$label    = sanitize_text_field( (string) ( $settings[ $key ] ?? '' ) );
	return '' !== trim( $label ) ? $label : (string) $defaults[ $key ];
}

/**
 * Keep a hex color, or the fallback when the value is empty.
 *
 * @param mixed  $value    Submitted color.
 * @param string $fallback Default hex color.
 * @return string
 */
function catazilo_sanitize_color( $value, $fallback ) {
	$color = sanitize_hex_color( (string) $value );
	return $color ? $color : $fallback;
}

/**
 * Theme accent detection from WordPress global styles and classic Customizer.
 * No plugin data is stored or overwritten as themes change.
 *
 * @return string A validated six-digit HEX color.
 */
function catazilo_detect_theme_accent() {
    $candidates = array();
    if ( function_exists( 'wp_get_global_settings' ) ) {
        $palette = wp_get_global_settings( array( 'color', 'palette' ) );
        if ( is_array( $palette ) ) {
            foreach ( array( 'theme', 'custom', 'default' ) as $source ) {
                if ( ! empty( $palette[ $source ] ) && is_array( $palette[ $source ] ) ) {
                    foreach ( $palette[ $source ] as $entry ) {
                        if ( ! is_array( $entry ) || empty( $entry['color'] ) ) { continue; }
                        $slug = strtolower( (string) ( $entry['slug'] ?? '' ) );
                        $priority = in_array( $slug, array( 'primary', 'accent', 'brand', 'accent-1', 'primary-color' ), true );
                        if ( $priority ) { $candidates[] = $entry['color']; }
                    }
                }
            }
        }
    }
    /**
     * Filters Customizer setting names checked for a theme accent color.
     * Includes names used by older custom themes; none of them is a color value.
     *
     * @param string[] $names theme_mod names.
     */
    $mods = (array) apply_filters( 'catazilo_theme_accent_mods', array( 'accent_color', 'primary_color', 'brand_color', 'theme_color', 'header_button_color' ) );
    foreach ( $mods as $name ) {
        $theme_color = get_theme_mod( $name, '' );
        if ( is_string( $theme_color ) && '' !== $theme_color ) { array_unshift( $candidates, $theme_color ); }
    }
    foreach ( $candidates as $candidate ) {
        $value = sanitize_hex_color( (string) $candidate );
        if ( $value ) { return $value; }
    }
    // Neutral fallback when the theme exposes no machine-readable accent.
    return '#666666';
}

/**
 * Choose white or dark text based on approximate background luminance.
 *
 * @param string $hex Six-digit HEX.
 * @return string
 */
function catazilo_accent_contrast( $hex ) {
    $hex = ltrim( (string) $hex, '#' );
    if ( 3 === strlen( $hex ) ) { $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]; }
    if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) { return '#ffffff'; }
    $r = hexdec( substr( $hex, 0, 2 ) );
    $g = hexdec( substr( $hex, 2, 2 ) );
    $b = hexdec( substr( $hex, 4, 2 ) );
    return ( ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 170 ) ? '#171717' : '#ffffff';
}

/**
 * Button colors and optional dashboard CSS.
 *
 * @return void
 */
function catazilo_print_design_css() {
	if ( is_admin() || ! catazilo_flag( 'enable_css' ) ) {
		return;
	}
	$settings  = catazilo_get_settings();
	$defaults  = catazilo_default_settings();
	$color_mode = in_array( $settings['brand_color_mode'] ?? 'auto', array( 'auto', 'custom' ), true ) ? $settings['brand_color_mode'] : 'auto';
	$accent = 'custom' === $color_mode
		? catazilo_sanitize_color( $settings['brand_custom_accent'] ?? '', $defaults['brand_custom_accent'] )
		: catazilo_detect_theme_accent();
	$hover = 'custom' === $color_mode
		? catazilo_sanitize_color( $settings['brand_custom_hover'] ?? '', $accent )
		: $accent;
	$contrast = catazilo_accent_contrast( $accent );
	// No separate hover color configured: derive a darker shade of the accent
	// (the same formula theme-colors.js uses), so hover states stay visible
	// without introducing a fixed color.
	$hover_contrast = catazilo_accent_contrast( $hover );
	if ( strtolower( (string) $hover ) === strtolower( (string) $accent ) ) {
		$hover          = 'color-mix(in srgb, ' . $accent . ' 85%, black)';
		$hover_contrast = $contrast;
	}
	if ( 'auto' === $color_mode ) {
		catazilo_register_frontend_assets();
		wp_enqueue_script( 'catazilo-theme-colors' );
	}
	$container = absint( $settings['container_max_width'] ?? $defaults['container_max_width'] );
	$container = max( 320, min( 2560, $container ? $container : 1280 ) );

	// In Auto mode the detected theme accent is used unless an explicit button
	// color is saved. Custom mode follows the chosen
	// accent with the same per-button override precedence.
	$explicit = array();
	foreach ( array( 'btn_bg', 'btn_text', 'btn_hover_bg', 'btn_hover_text', 'btn_border_color' ) as $key ) {
		$explicit[ $key ] = catazilo_is_explicit_color( $key, $settings[ $key ] ?? '' );
	}
	$btn_bg          = $explicit['btn_bg'] ? catazilo_sanitize_color( $settings['btn_bg'], $accent ) : $accent;
	$btn_text        = $explicit['btn_text'] ? catazilo_sanitize_color( $settings['btn_text'], $contrast ) : $contrast;
	$btn_hover_bg    = $explicit['btn_hover_bg'] ? catazilo_sanitize_color( $settings['btn_hover_bg'], $hover ) : $hover;
	$btn_hover_text  = $explicit['btn_hover_text'] ? catazilo_sanitize_color( $settings['btn_hover_text'], $hover_contrast ) : $hover_contrast;
	$btn_border      = $explicit['btn_border_color'] ? catazilo_sanitize_color( $settings['btn_border_color'], $accent ) : $accent;

	$vars = array(
		'--catazilo-container-width'   => $container . 'px',
		'--catazilo-accent'            => $accent,
		'--catazilo-accent-hover'      => $hover,
		'--catazilo-accent-contrast'   => $contrast,
		// Light accents are darkened for small text and the white checkbox tick.
		'--catazilo-accent-strong'     => '#171717' === $contrast ? 'color-mix(in srgb, ' . $accent . ' 45%, black)' : $accent,
		'--catazilo-quote-bg'          => $btn_bg,
		'--catazilo-quote-text'        => $btn_text,
		'--catazilo-btn-bg'            => $btn_bg,
		'--catazilo-btn-color'         => $btn_text,
		'--catazilo-btn-hover-bg'      => $btn_hover_bg,
		'--catazilo-btn-hover-color'   => $btn_hover_text,
		'--catazilo-btn-padding-top'   => max( 0, min( 80, absint( $settings['btn_padding_top'] ?? $defaults['btn_padding_top'] ) ) ) . 'px',
		'--catazilo-btn-padding-right' => max( 0, min( 80, absint( $settings['btn_padding_right'] ?? $defaults['btn_padding_right'] ) ) ) . 'px',
		'--catazilo-btn-padding-bottom'=> max( 0, min( 80, absint( $settings['btn_padding_bottom'] ?? $defaults['btn_padding_bottom'] ) ) ) . 'px',
		'--catazilo-btn-padding-left'  => max( 0, min( 80, absint( $settings['btn_padding_left'] ?? $defaults['btn_padding_left'] ) ) ) . 'px',
		'--catazilo-btn-radius'        => max( 0, min( 999, absint( $settings['btn_border_radius'] ?? $settings['button_radius'] ?? $defaults['btn_border_radius'] ) ) ) . 'px',
		'--catazilo-btn-border-color'  => $btn_border,
		'--catazilo-btn-border-width'  => max( 0, min( 20, absint( $settings['btn_border_width'] ?? $defaults['btn_border_width'] ) ) ) . 'px',
		'--catazilo-availability-bg'   => catazilo_sanitize_color( $settings['availability_bg'] ?? '', $defaults['availability_bg'] ),
		'--catazilo-availability-text' => catazilo_sanitize_color( $settings['availability_text'] ?? '', $defaults['availability_text'] ),
		'--catazilo-sidebar-background' => catazilo_sanitize_color( $settings['sidebar_background'] ?? '', $defaults['sidebar_background'] ),
		'--catazilo-sidebar-scrollbar'  => catazilo_sanitize_color( $settings['sidebar_scrollbar'] ?? '', $defaults['sidebar_scrollbar'] ),
		'--catazilo-sticky-offset'      => max( 0, min( 400, absint( $settings['filter_sticky_offset'] ?? 0 ) ) ) . 'px',
	);
	if ( 'serif' === ( $settings['card_title_font'] ?? 'theme' ) ) {
		$vars['--catazilo-card-title-font'] = 'Georgia, "Times New Roman", serif';
	}

	$css = ':root{';
	foreach ( $vars as $name => $value ) {
		$css .= $name . ':' . $value . ';';
	}
	$css .= '}';

	// Printed by WordPress as an inline style (no plugin-echoed <style> tag).
	wp_register_style( 'catazilo-design', false, array(), CATAZILO_VERSION );
	wp_enqueue_style( 'catazilo-design' );
	wp_add_inline_style( 'catazilo-design', wp_strip_all_tags( $css ) );

	// The browser-side theme detector must not replace explicit user overrides.
	if ( wp_script_is( 'catazilo-theme-colors', 'enqueued' ) ) {
		$color_flags = array();
		foreach ( $explicit as $key => $is_explicit ) {
			$color_flags[ str_replace( '_', '-', $key ) ] = $is_explicit ? 1 : 0;
		}
		wp_add_inline_script( 'catazilo-theme-colors', 'window.cataziloColorFlags = ' . wp_json_encode( $color_flags ) . ';', 'before' );
	}
}

/**
 * Wrap every table in a product description in a horizontally scrollable,
 * keyboard-focusable region, so wide specification tables never widen the
 * page on phones. Works for Gutenberg, Classic Editor and plain HTML tables.
 * Opening and closing tags are replaced one-for-one, so nesting stays valid.
 *
 * @param string $html Rendered description HTML.
 * @return string
 */
function catazilo_wrap_description_tables( $html ) {
	$html = (string) $html;
	if ( false === stripos( $html, '<table' ) ) {
		return $html;
	}
	$label = esc_attr__( 'Table, scroll sideways to see all columns', 'catazilo' );
	$html  = preg_replace( '/<table\b/i', '<div class="catazilo-table-scroll" role="region" tabindex="0" aria-label="' . $label . '"><table', $html );
	return (string) preg_replace( '#</table\s*>#i', '</table></div>', (string) $html );
}

/**
 * Enqueue frontend styles and scripts when the relevant features are enabled.
 *
 * @param bool $gallery Whether gallery behavior is needed.
 * @param bool $filters Whether catalog filters are present.
 * @return void
 */
function catazilo_enqueue_frontend( $gallery = false, $filters = false ) {
	catazilo_register_frontend_assets();

	if ( catazilo_flag( 'enable_css' ) ) {
		wp_enqueue_style( 'catazilo-frontend' );
		if ( $gallery ) {
			wp_enqueue_style( 'catazilo-gallery' );
		}
	}

	if ( catazilo_flag( 'enable_js' ) ) {
		if ( $gallery ) {
			wp_enqueue_script( 'catazilo-gallery' );
		}
		if ( $filters ) {
			wp_enqueue_script( 'catazilo-filters' );
		}
	}
}

/**
 * Prefix spreadsheet formula characters so exported CSV cells stay inert.
 *
 * @param string $value Cell value.
 * @return string
 */
function catazilo_csv_formula_safe( $value ) {
	$value = (string) $value;
	if ( preg_match( '/^[=+\-@\t\r]/', $value ) ) {
		return "'" . $value;
	}
	return $value;
}

/**
 * Normalize one filter value or a list of values into unique slugs.
 *
 * @param mixed $value Request value.
 * @return string[]
 */
function catazilo_request_slugs( $value ) {
	$items = is_array( $value ) ? $value : array( $value );
	$slugs = array();
	foreach ( $items as $item ) {
		if ( is_array( $item ) ) {
			continue;
		}
		$slug = sanitize_title( (string) $item );
		if ( '' !== $slug && '0' !== $slug ) {
			$slugs[] = $slug;
		}
	}
	return array_values( array_unique( $slugs ) );
}

/**
 * Term IDs that remain available across all matching catalog products.
 *
 * Uses the already prepared main catalog query (including active taxonomy,
 * search and attribute constraints), not just products on the current page.
 * Returns null if there is no narrowing selection, preserving the full menu.
 *
 * @return array<string, array<int, int>>|null
 */
/**
 * Count published catalog products for each taxonomy term, under the active filters.
 * Counts are calculated for the entire filtered result set, not the current page.
 * One product contributes at most once to a given term's count.
 *
 * @return array<string,array<int,int>> Taxonomy => term ID => matching product count.
 */
function catazilo_filter_term_counts() {
	static $counts = null;
	if ( null !== $counts ) {
		return $counts;
	}
	$counts = array();
	if ( ! is_post_type_archive( catazilo_post_type() ) && ! is_tax( array( catazilo_taxonomy( 'category' ), catazilo_taxonomy( 'tag' ) ) ) ) {
		return $counts;
	}
	global $wp_query;
	if ( ! $wp_query instanceof WP_Query ) {
		return $counts;
	}
	$counts = Catazilo\Filter_Sidebar::term_counts( $wp_query->query_vars );
	return $counts;
}

/**
 * Available terms for active catalog filters. No selection leaves all terms visible.
 *
 * @return array<string,array<int,int>>|null
 */
function catazilo_available_filter_term_ids() {
    $filters = catazilo_current_filters();
    $narrowed = '' !== $filters['cz_q'] || '' !== $filters['cz_sku'] || '' !== $filters['cz_cat']
        || ! empty( $filters['cz_brand'] ) || ! empty( $filters['cz_category'] )
        || ! empty( $filters['cz_tag'] ) || ! empty( $filters['cz_attr'] )
        || is_tax( array( catazilo_taxonomy( 'category' ), catazilo_taxonomy( 'tag' ) ) );
    if ( ! $narrowed ) {
        return null;
    }
    $available = array();
    foreach ( catazilo_filter_term_counts() as $taxonomy => $term_counts ) {
        $available[ $taxonomy ] = array_map( 'intval', array_keys( $term_counts ) );
    }
    return $available;
}

/**
 * Checkbox list for one sidebar filter.
 *
 * @param string        $taxonomy Taxonomy name.
 * @param string        $name     Input name, including [] when several values are allowed.
 * @param array<int, string> $selected Selected slugs.
 * @return string
 */
function catazilo_filter_checks( $taxonomy, $name, $selected, $available_ids = null ) {
    $terms = get_terms(
        array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => true,
            'orderby'    => 'name',
            'order'      => 'ASC',
        )
    );
    if ( is_wp_error( $terms ) || ! $terms ) {
        return '';
    }
    // Measurement-aware A-Z / Z-A ordering (fractions, units); see Catazilo\Filter_Sidebar.
    $terms = Catazilo\Filter_Sidebar::sort_terms( $terms, Catazilo\Filter_Sidebar::sort_direction() );
    $selected = array_map( 'strval', (array) $selected );
    $counts = catazilo_filter_term_counts();
    $html = '<div class="catazilo-checks">';
    foreach ( $terms as $term ) {
        if ( is_array( $available_ids ) && ! in_array( (int) $term->term_id, $available_ids, true ) && ! in_array( $term->slug, $selected, true ) ) {
            continue;
        }
        $count = (int) ( $counts[ $taxonomy ][ (int) $term->term_id ] ?? 0 );
        /* translators: %d: number of products. */
        $html .= '<label class="catazilo-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $term->slug ) . '" ' . checked( in_array( $term->slug, $selected, true ), true, false ) . ' /> <span class="catazilo-check-name">' . esc_html( $term->name ) . '</span><span class="catazilo-filter-count" aria-label="' . esc_attr( sprintf( _n( '%d product', '%d products', $count, 'catazilo' ), $count ) ) . '">(' . esc_html( number_format_i18n( $count ) ) . ')</span></label>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Active catalog filters from the current request.
 *
 * @return array<string, mixed>
 */
function catazilo_current_filters() {
	$filters = array(
		'cz_q'          => '',
		'cz_sku'        => '',
		'cz_cat'        => '',
		'cz_tag'        => array(),
		'cz_brand'     => array(),
		'cz_category' => array(),
		'orderby'        => '',
		'cz_attr'       => array(),
	);

	if ( isset( $_GET['cz_q'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters['cz_q'] = sanitize_text_field( wp_unslash( $_GET['cz_q'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	if ( isset( $_GET['cz_sku'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters['cz_sku'] = sanitize_text_field( wp_unslash( $_GET['cz_sku'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	if ( isset( $_GET['cz_cat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters['cz_cat'] = sanitize_title( wp_unslash( $_GET['cz_cat'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '0' === $filters['cz_cat'] ) {
			$filters['cz_cat'] = '';
		}
	}

	if ( isset( $_GET['cz_tag'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters['cz_tag'] = catazilo_request_slugs( wp_unslash( $_GET['cz_tag'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only filter; sanitize_title() per value in catazilo_request_slugs().
	}

	if ( isset( $_GET['cz_brand'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters['cz_brand'] = catazilo_request_slugs( wp_unslash( $_GET['cz_brand'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only filter; sanitize_title() per value in catazilo_request_slugs().
	}

	if ( isset( $_GET['cz_category'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filters['cz_category'] = catazilo_request_slugs( wp_unslash( $_GET['cz_category'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only filter; sanitize_title() per value in catazilo_request_slugs().
		$filters['cz_category'] = array_slice( $filters['cz_category'], 0, 1 ); // Flooring Types is single-select.
	}

	if ( isset( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = sanitize_key( wp_unslash( $_GET['orderby'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( catazilo_sort_options()[ $orderby ] ) ) {
			$filters['orderby'] = $orderby;
		}
	}

	if ( isset( $_GET['cz_attr'] ) && is_array( $_GET['cz_attr'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( wp_unslash( $_GET['cz_attr'] ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys via sanitize_title(), values via catazilo_request_slugs().
			$slug  = sanitize_title( (string) $key );
			$terms = catazilo_request_slugs( $value );
			if ( '' !== $slug && $terms ) {
				$filters['cz_attr'][ $slug ] = $terms;
			}
		}
	}

	return $filters;
}

/**
 * Single product layout choices.
 *
 * @return array<string, string>
 */
function catazilo_single_layouts() {
	return array(
		'split'     => __( 'Split', 'catazilo' ),
		'stacked'   => __( 'Stacked', 'catazilo' ),
		'gallery'   => __( 'Gallery focus', 'catazilo' ),
		'editorial' => __( 'Editorial', 'catazilo' ),
	);
}

/**
 * Product card designs (Settings > Catalog). One card template renders all
 * four; the design is a class on the card, so every plugin grid follows it.
 *
 * @return array<string, string>
 */
function catazilo_card_styles() {
	return array(
		'minimal'   => __( 'Minimal', 'catazilo' ),
		'modern'    => __( 'Modern Commerce', 'catazilo' ),
		'editorial' => __( 'Editorial', 'catazilo' ),
		'showcase'  => __( 'Showcase', 'catazilo' ),
	);
}

/**
 * Card design for a requested value (a key of catazilo_card_styles()).
 * Any other value, including '', uses the saved setting.
 *
 * @param string $value Requested design.
 * @return string
 */
function catazilo_resolve_card_style( $value = '' ) {
	$value  = sanitize_key( (string) $value );
	$styles = catazilo_card_styles();
	if ( isset( $styles[ $value ] ) ) {
		return $value;
	}
	$settings = catazilo_get_settings();
	$saved    = sanitize_key( (string) ( $settings['card_style'] ?? '' ) );
	return isset( $styles[ $saved ] ) ? $saved : 'minimal';
}

/**
 * Catalog address with filter arguments. Tags, brands, and collections stay on this address.
 *
 * @param array<string, string> $args Query arguments to set. Empty values are removed.
 * @return string
 */
function catazilo_catalog_filter_url( $args = array() ) {
	$base = get_post_type_archive_link( catazilo_post_type() );
	$base = is_string( $base ) ? $base : home_url( '/' );
	$clean = array();
	foreach ( $args as $key => $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' !== $value ) {
			$clean[ $key ] = $value;
		}
	}
	return $clean ? add_query_arg( $clean, $base ) : $base;
}

/**
 * Products directly in a collection, plus products matching its smart tags.
 *
 * @param \WP_Term $term Collection.
 * @return array<int|string, mixed>
 */
function catazilo_collection_tax_query( $term ) {
	$direct = array(
		'taxonomy'         => catazilo_taxonomy( 'category' ),
		'field'            => 'term_id',
		'terms'            => array( (int) $term->term_id ),
		'include_children' => true,
	);
	$tags = array_values( array_filter( array_map( 'absint', (array) get_term_meta( $term->term_id, catazilo_term_meta_key( 'smart_tags' ), true ) ) ) );
	if ( ! $tags ) {
		return array( $direct );
	}
	return array(
		'relation' => 'OR',
		$direct,
		array(
			'taxonomy' => catazilo_taxonomy( 'tag' ),
			'field'    => 'term_id',
			'terms'    => $tags,
		),
	);
}
