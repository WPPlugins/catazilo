<?php
/**
 * Admin menu, assets, duplication, and notices.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress admin integration.
 */
class Admin_Screens {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'register_submenus' ), 11 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_catazilo_duplicate_product', array( __CLASS__, 'duplicate_product' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'category_filter' ) );

		Admin_Overview::init();
		Product_List_Table::init();
		Category_Fields::init();
	}

	/**
	 * Menu slug. Opens the product list.
	 *
	 * @return string
	 */
	public static function menu() {
		return 'edit.php?post_type=' . catazilo_post_type();
	}

	/**
	 * Top-level Products menu.
	 *
	 * @return void
	 */
	public static function register_menu() {
		$label = __( 'Catazilo', 'catazilo' );
		add_menu_page(
			$label,
			$label,
			'edit_posts',
			self::menu(),
			'',
			'dashicons-portfolio',
			56
		);
	}

	/**
	 * Remaining submenu items. All Products is added by WordPress core.
	 *
	 * @return void
	 */
	public static function register_submenus() {
		global $submenu;

		if ( isset( $submenu[ self::menu() ] ) ) {
			foreach ( $submenu[ self::menu() ] as $index => $item ) {
				if ( isset( $item[2] ) && self::menu() === $item[2] && __( 'Products', 'catazilo' ) === $item[0] ) {
					unset( $submenu[ self::menu() ][ $index ] );
				}
			}
		}

		add_submenu_page(
			self::menu(),
			__( 'Add New Product', 'catazilo' ),
			__( 'Add New Product', 'catazilo' ),
			'edit_posts',
			'post-new.php?post_type=' . catazilo_post_type()
		);

		add_submenu_page(
			self::menu(),
			__( 'Tags', 'catazilo' ),
			__( 'Tags', 'catazilo' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'tag' ) . '&post_type=' . catazilo_post_type()
		);

		add_submenu_page(
			self::menu(),
			catazilo_catalog_label( 'vendor' ),
			catazilo_catalog_label( 'vendor' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'brand' ) . '&post_type=' . catazilo_post_type()
		);

		add_submenu_page(
			self::menu(),
			catazilo_catalog_label( 'collection' ),
			catazilo_catalog_label( 'collection' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'category' ) . '&post_type=' . catazilo_post_type()
		);

		add_submenu_page(
			self::menu(),
			__( 'Attributes', 'catazilo' ),
			__( 'Attributes', 'catazilo' ),
			'manage_categories',
			'catazilo-attributes',
			array( __CLASS__, 'render_attributes' )
		);

		add_submenu_page(
			self::menu(),
			__( 'Import / Export', 'catazilo' ),
			__( 'Import / Export', 'catazilo' ),
			'manage_options',
			'catazilo-import-export',
			array( __CLASS__, 'render_import' )
		);

		add_submenu_page(
			self::menu(),
			__( 'Settings', 'catazilo' ),
			__( 'Settings', 'catazilo' ),
			'manage_options',
			'catazilo-settings',
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Keep catalog screens under the plugin menu.
	 *
	 * @param string $parent Parent menu slug.
	 * @return string
	 */
	public static function parent_file( $parent ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return $parent;
		}
		if ( catazilo_post_type() === $screen->post_type || in_array( $screen->taxonomy, array_values( Data_Keys::taxonomies() ), true ) ) {
			return self::menu();
		}
		return $parent;
	}

	/**
	 * Highlight the matching submenu.
	 *
	 * @param string $submenu Submenu file.
	 * @return string
	 */
	public static function submenu_file( $submenu ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return $submenu;
		}
		if ( catazilo_post_type() === $screen->post_type && 'post' === $screen->base ) {
			return 'edit.php?post_type=' . catazilo_post_type();
		}
		if ( catazilo_post_type() === $screen->post_type && 'post-new' === $screen->base ) {
			return 'post-new.php?post_type=' . catazilo_post_type();
		}
		return $submenu;
	}

	/**
	 * Admin assets on plugin screens only.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_product = catazilo_post_type() === $screen->post_type;
		// WordPress derives custom post-type submenu screen IDs differently across
		// versions / menu registration. Check the actual page slug and hook as well.
		// Read-only: decides which admin assets to load; nothing is changed.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$plugin_pages = array( 'catazilo-settings', 'catazilo-attributes', 'catazilo-import-export' );
		$is_plugin_page = in_array( $page, $plugin_pages, true );
		$is_plugin_hook = false !== strpos( (string) $hook, 'catazilo-' );
		$is_plugin  = in_array(
			$screen->id,
			array(
				'toplevel_page_catazilo',
				'catazilo_page_catazilo-attributes',
				'catazilo_page_catazilo-import-export',
				'catazilo_page_catazilo-settings',
				catazilo_post_type() . '_page_catazilo-attributes',
				catazilo_post_type() . '_page_catazilo-import-export',
				catazilo_post_type() . '_page_catazilo-settings',
			),
			true
		);
		$is_plugin = $is_plugin || $is_plugin_page || $is_plugin_hook;
		$is_settings = 'catazilo-settings' === $page || false !== strpos( (string) $hook, 'catazilo-settings' );
		$is_attrs    = 'catazilo-attributes' === $page || false !== strpos( (string) $hook, 'catazilo-attributes' );
		$is_taxonomy = in_array( $screen->taxonomy, array_values( Data_Keys::taxonomies() ), true );

		if ( ! $is_product && ! $is_plugin && ! $is_taxonomy ) {
			return;
		}

		wp_enqueue_style(
			'catazilo-admin',
			CATAZILO_URL . 'assets/css/admin-screens.css',
			array(),
			file_exists( CATAZILO_PATH . 'assets/css/admin-screens.css' ) ? (string) filemtime( CATAZILO_PATH . 'assets/css/admin-screens.css' ) : CATAZILO_VERSION
		);

		$deps = array( 'jquery' );
		if ( $is_product && in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
			$deps[] = 'jquery-ui-sortable';
			$deps[] = 'wp-util';
			$deps = array_merge( $deps, array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-data', 'wp-components', 'wp-i18n' ) );
		}

		wp_enqueue_script(
			'catazilo-admin',
			CATAZILO_URL . 'assets/js/admin-screens.js',
			$deps,
			file_exists( CATAZILO_PATH . 'assets/js/admin-screens.js' ) ? (string) filemtime( CATAZILO_PATH . 'assets/js/admin-screens.js' ) : CATAZILO_VERSION,
			true
		);

		wp_localize_script(
			'catazilo-admin',
			'cataziloAdmin',
			array(
				'galleryTitle'  => __( 'Add gallery images', 'catazilo' ),
				'galleryButton' => __( 'Add to gallery', 'catazilo' ),
				'chooseImage'   => __( 'Choose image', 'catazilo' ),
				'useImage'      => __( 'Use this image', 'catazilo' ),
				'remove'        => __( 'Remove', 'catazilo' ),
				'importNonce'   => wp_create_nonce( 'catazilo_import_batch' ),
				'postType'      => catazilo_post_type(),
			)
		);

		if ( $is_product && in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'catazilo-product-editor',
				CATAZILO_URL . 'assets/js/product-editor.js',
				array(),
				CATAZILO_VERSION,
				true
			);
			wp_localize_script(
				'catazilo-product-editor',
				'cataziloEditor',
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( Attribute_Value_Manager::NONCE ),
					'adding'   => __( 'Adding…', 'catazilo' ),
					'failed'   => __( 'The values could not be added. Try again.', 'catazilo' ),
					'emptyAdd' => __( 'Enter at least one value.', 'catazilo' ),
				)
			);
			wp_enqueue_script(
				'catazilo-gallery-admin',
				CATAZILO_URL . 'assets/js/gallery-admin.js',
				array( 'jquery', 'jquery-ui-sortable', 'media-editor' ),
				CATAZILO_VERSION,
				true
			);
			wp_localize_script(
				'catazilo-gallery-admin',
				'cataziloGallery',
				array(
					'title'       => __( 'Add gallery images', 'catazilo' ),
					'button'      => __( 'Add to gallery', 'catazilo' ),
					'remove'      => __( 'Remove from gallery', 'catazilo' ),
					'removeLabel' => __( 'Remove from this gallery (the file stays in the Media Library)', 'catazilo' ),
					'removed'     => __( 'Image removed from the gallery. The file is still in the Media Library.', 'catazilo' ),
					/* translators: 1: position, 2: image count, 3: image title. */
					'itemLabel'   => __( 'Image %1$d of %2$d: %3$s', 'catazilo' ),
					/* translators: 1: position, 2: image count, 3: attachment ID. */
					'itemMissing' => __( 'Image %1$d of %2$d: missing file (ID %3$d)', 'catazilo' ),
					/* translators: 1: new position, 2: image count. */
					'moved'       => __( 'Moved to position %1$d of %2$d.', 'catazilo' ),
					'countOne'    => __( '1 image', 'catazilo' ),
					/* translators: %1$d: number of images. */
					'countMany'   => __( '%1$d images', 'catazilo' ),
					/* translators: %1$d: number of images. */
					'added'       => __( '%1$d image(s) added.', 'catazilo' ),
					/* translators: %1$d: number of images. */
					'skipped'     => __( '%1$d already in the gallery.', 'catazilo' ),
				)
			);
		}

		if ( $is_attrs ) {
			wp_enqueue_script( 'catazilo-attribute-values', CATAZILO_URL . 'assets/js/attribute-value-manager.js', array(), CATAZILO_VERSION, true );
			wp_localize_script(
				'catazilo-attribute-values',
				'cataziloAttributeValues',
				array(
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'failed'      => __( 'The change could not be saved. Try again.', 'catazilo' ),
					'emptyAdd'    => __( 'Enter at least one value.', 'catazilo' ),
					'nameLabel'   => __( 'Value name', 'catazilo' ),
					/* translators: %s: value name. */
					'selectLabel' => __( 'Select %s', 'catazilo' ),
				)
			);
		}

		if ( $is_taxonomy || $is_settings ) {
			wp_enqueue_media();
		}

		if ( $is_settings ) {
			wp_enqueue_script( 'catazilo-shortcode-generator', CATAZILO_URL . 'assets/js/shortcode-builder.js', array(), CATAZILO_VERSION, true );
			wp_localize_script(
				'catazilo-shortcode-generator',
				'cataziloGenerator',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'i18n'    => array(
						'brand'        => catazilo_catalog_label( 'vendor_singular' ),
						'category'     => catazilo_catalog_label( 'collection_singular' ),
						'color'        => __( 'Color', 'catazilo' ),
						'collection'   => __( 'Collection', 'catazilo' ),
						'only'         => __( 'Only', 'catazilo' ),
						'all'          => __( 'All published products', 'catazilo' ),
						'filtersOn'    => __( 'Filter sidebar with search on the left', 'catazilo' ),
						'filtersOff'   => __( 'No filter sidebar; products use the full width', 'catazilo' ),
						/* translators: 1: products per page, 2: column count. */
						'grid'         => __( '%1$s per page, %2$s columns on desktop', 'catazilo' ),
						'defaultLimit' => (string) catazilo_products_per_page(),
						'full'         => __( 'Full width', 'catazilo' ),
						/* translators: %s: maximum width such as 1280px. */
						'boxed'        => __( 'Boxed and centered, maximum %s', 'catazilo' ),
						'noPages'      => __( 'No pagination', 'catazilo' ),
						'counting'     => __( 'Counting matching products…', 'catazilo' ),
						'one'          => __( '1 matching published product', 'catazilo' ),
						/* translators: %d: number of products. */
						'many'         => __( '%d matching published products', 'catazilo' ),
					),
				)
			);
			wp_localize_script(
				'catazilo-admin',
				'cataziloSettings',
				array(
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'nonce'      => wp_create_nonce( 'catazilo_settings_ajax' ),
					'baseUrl'    => admin_url( 'admin.php?page=catazilo-settings' ),
					'tabs'       => Options_Store::tabs(),
					'i18n'       => array(
						'saving'        => __( 'Saving…', 'catazilo' ),
						'save'          => __( 'Save Changes', 'catazilo' ),
						'saved'         => __( 'Settings saved.', 'catazilo' ),
						'noChanges'     => __( 'No changes to save.', 'catazilo' ),
						'unsaved'       => __( 'You have unsaved changes', 'catazilo' ),
						'allSaved'      => __( 'All changes saved', 'catazilo' ),
						'network'       => __( 'The settings could not be saved because the connection failed. Your changes are still in the form. Check your connection and try again.', 'catazilo' ),
						'failed'        => __( 'The settings could not be saved. Your changes are still in the form.', 'catazilo' ),
						'invalid'       => __( 'Please correct the highlighted field before saving.', 'catazilo' ),
						'leave'         => __( 'You have unsaved changes. Leave without saving?', 'catazilo' ),
						'confirmReset'  => __( 'Restore the default design and display settings? Products, permalinks, labels, contact details and button links are kept. This cannot be undone.', 'catazilo' ),
						'resetDone'     => __( 'Defaults restored. Reloading…', 'catazilo' ),
						'copied'        => __( 'Copied to clipboard.', 'catazilo' ),
						'copyFailed'    => __( 'Copy failed. Select the text and copy it manually.', 'catazilo' ),
						'noResults'     => __( 'No settings match your search.', 'catazilo' ),
						/* translators: %d: number of matching settings. */
						'results'       => __( '%d matching settings', 'catazilo' ),
						'hexInvalid'    => __( 'Enter a valid HEX color, such as #2563EB.', 'catazilo' ),
						'urlInvalid'    => __( 'Enter a full web address that starts with https:// or http://.', 'catazilo' ),
						'dismiss'       => __( 'Dismiss', 'catazilo' ),
					),
				)
			);
		}
	}

	/**
	 * Print a fixed inline SVG icon (24px grid, stroke icons). Names map to
	 * hard-coded markup only, so no user input can reach the SVG.
	 *
	 * @param string $name Icon name.
	 * @return void
	 */
	public static function icon( $name ) {
		$paths = array(
			'box'      => '<path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
			'check'    => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
			'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
			'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
			'folder'   => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
			'award'    => '<circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 7 5-3 5 3-1.5-7"/>',
			'tag'      => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
			'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'upload'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5M12 3v12"/>',
			'external' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/>',
			'home'     => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1Z"/>',
			'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 0 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 0 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 0 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 0 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
			'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'file'     => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z"/><path d="M14 3v6h6M8 13h8M8 17h5"/>',
			'palette'  => '<circle cx="13.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/><circle cx="8.5" cy="7.5" r="1"/><circle cx="6.5" cy="12.5" r="1"/><path d="M12 2a10 10 0 0 0 0 20c.9 0 1.6-.7 1.6-1.6 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1 0-.9.7-1.6 1.6-1.6H16a6 6 0 0 0 6-6c0-4.9-4.5-8.6-10-8.6Z"/>',
			'code'     => '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
			'sliders'  => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
			'copy'     => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'reset'    => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
			'alert'    => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
			'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return;
		}
		echo wp_kses(
			'<svg class="catazilo-admin-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true">' . $paths[ $name ] . '</svg>',
			catazilo_kses_allowed_svg()
		);
	}

	/**
	 * Duplicate link on the products list.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ) {
		if ( catazilo_post_type() !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			admin_url( 'admin.php?action=catazilo_duplicate_product&post=' . $post->ID ),
			'catazilo_duplicate_' . $post->ID
		);
		$actions['catazilo_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'catazilo' ) . '</a>';
		return $actions;
	}

	/**
	 * Copy a product, its terms, and image references. Media files are not copied.
	 *
	 * @return void
	 */
	public static function duplicate_product() {
		$post_id = absint( $_GET['post'] ?? 0 );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this product.', 'catazilo' ) );
		}
		check_admin_referer( 'catazilo_duplicate_' . $post_id );

		$post = get_post( $post_id );
		if ( ! $post || catazilo_post_type() !== $post->post_type ) {
			wp_die( esc_html__( 'Product not found.', 'catazilo' ) );
		}

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => catazilo_post_type(),
					'post_status'  => 'draft',
					'post_title'   => $post->post_title . ' ' . __( '(Copy)', 'catazilo' ),
					'post_content' => $post->post_content,
					'post_excerpt' => $post->post_excerpt,
					'post_author'  => get_current_user_id(),
					'menu_order'   => $post->menu_order,
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		$meta = get_post_meta( $post_id );
		// Identity fields stay with the original: a copy is a new product. Copying
		// the SKU would create two records that claim the same identifier.
		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', catazilo_meta_key( 'sku' ), catazilo_meta_key( 'source_product' ), catazilo_meta_key( 'woo_details' ), catazilo_meta_key( 'demo_example' ), catazilo_meta_key( 'drafted_as_duplicate' ) );
		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_id, $key, maybe_unserialize( $value ) );
			}
		}

		$taxonomies = get_object_taxonomies( catazilo_post_type() );
		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $new_id, $terms, $taxonomy, false );
			}
		}

		/**
		 * Fires after a product has been duplicated.
		 *
		 * @param int $new_id  New product ID.
		 * @param int $post_id Source product ID.
		 */
		do_action( 'catazilo_product_duplicated', $new_id, $post_id );

		wp_safe_redirect(
			add_query_arg(
				array(
					'post'           => $new_id,
					'action'         => 'edit',
					'catazilo_notice'  => 'duplicated',
				),
				admin_url( 'post.php' )
			)
		);
		exit;
	}

	/**
	 * Category dropdown on the products list.
	 *
	 * @return void
	 */
	public static function category_filter() {
		add_action(
			'restrict_manage_posts',
			static function ( $post_type ) {
				if ( catazilo_post_type() !== $post_type ) {
					return;
				}
				$selected = isset( $_GET['catazilo_cat'] ) ? absint( wp_unslash( $_GET['catazilo_cat'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_dropdown_categories(
					array(
						'taxonomy'        => catazilo_taxonomy( 'category' ),
						'name'            => 'catazilo_cat',
						'show_option_all' => __( 'All collections', 'catazilo' ),
						'hide_empty'      => false,
						'hierarchical'    => true,
						'selected'        => $selected,
						'value_field'     => 'term_id',
						'orderby'         => 'name',
					)
				);
			}
		);

		add_action(
			'pre_get_posts',
			static function ( $query ) {
				if ( ! is_admin() || ! $query->is_main_query() || catazilo_post_type() !== $query->get( 'post_type' ) ) {
					return;
				}
				$term_id = isset( $_GET['catazilo_cat'] ) ? absint( wp_unslash( $_GET['catazilo_cat'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( ! $term_id ) {
					return;
				}
				$query->set(
					'tax_query',
					array(
						array(
							'taxonomy'         => catazilo_taxonomy( 'category' ),
							'field'            => 'term_id',
							'terms'            => $term_id,
							'include_children' => true,
						),
					)
				);
			}
		);
	}

	/**
	 * Admin notices for plugin actions.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( ! self::is_catazilo_screen() ) {
			return;
		}
		if ( isset( $_GET['catazilo_notice'] ) && 'duplicated' === sanitize_key( wp_unslash( $_GET['catazilo_notice'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Product duplicated as a draft. Media files were reused, not copied. Enter a new SKU for this product before publishing.', 'catazilo' ) . '</p></div>';
		}

		if ( isset( $_GET['catazilo_notice'] ) && 'export_empty' === sanitize_key( wp_unslash( $_GET['catazilo_notice'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Select at least one product to export.', 'catazilo' ) . '</p></div>';
		}

		$notice = get_transient( 'catazilo_admin_notice_' . get_current_user_id() );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( 'catazilo_admin_notice_' . get_current_user_id() );
		$type = ( isset( $notice['type'] ) && 'error' === $notice['type'] ) ? 'error' : 'success';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}

	/**
	 * Whether the current admin screen belongs to Catazilo: its menu pages and
	 * the product, category, brand, tag and attribute screens.
	 *
	 * @return bool
	 */
	public static function is_catazilo_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( catazilo_post_type() === $screen->post_type ) {
			return true;
		}
		if ( '' !== (string) $screen->taxonomy && Data_Keys::owns_taxonomy( (string) $screen->taxonomy ) ) {
			return true;
		}
		return false !== strpos( (string) $screen->id, 'catazilo' );
	}

	/**
	 * Attributes screen.
	 *
	 * @return void
	 */
	public static function render_attributes() {
		if ( ! current_user_can( 'manage_categories' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage attributes.', 'catazilo' ) );
		}
		self::handle_attribute_post();
		include CATAZILO_PATH . 'admin/views/attribute-manager.php';
	}

	/**
	 * Save or delete an attribute.
	 *
	 * @return void
	 */
	private static function handle_attribute_post() {
		if ( empty( $_POST['catazilo_attribute_action'] ) ) {
			return;
		}
		check_admin_referer( 'catazilo_save_attribute' );
		$action = sanitize_key( wp_unslash( $_POST['catazilo_attribute_action'] ) );

		if ( 'delete' === $action ) {
			$result = Attribute_Registry::delete( sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) ) );
		} else {
			$slug   = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
			$result = Attribute_Registry::save(
				array(
					'name'         => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
					'slug'         => $slug,
					'filter_label' => sanitize_text_field( wp_unslash( $_POST['filter_label'] ?? '' ) ),
					'visible'      => empty( $_POST['visible'] ) ? 0 : 1,
					'filterable'   => empty( $_POST['filterable'] ) ? 0 : 1,
					'position'     => absint( $_POST['position'] ?? 0 ),
				),
				sanitize_title( wp_unslash( $_POST['original_slug'] ?? '' ) )
			);
			if ( ! is_wp_error( $result ) ) {
				self::save_attribute_values( $slug );
			}
		}

		if ( is_wp_error( $result ) ) {
			set_transient( 'catazilo_admin_notice_' . get_current_user_id(), array( 'type' => 'error', 'message' => $result->get_error_message() ), 60 );
		} else {
			set_transient(
				'catazilo_admin_notice_' . get_current_user_id(),
				array(
					'type'    => 'success',
					'message' => 'delete' === $action ? __( 'Attribute deleted.', 'catazilo' ) : __( 'Attribute saved.', 'catazilo' ),
				),
				60
			);
		}

		wp_safe_redirect( admin_url( 'admin.php?page=catazilo-attributes' . ( 'delete' === $action ? '' : '&edit=' . rawurlencode( sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) ) ) ) ) );
		exit;
	}

	/**
	 * Rename, remove, or add attribute values such as L, M, and XL.
	 *
	 * @param string $slug Attribute slug.
	 * @return void
	 */
	private static function save_attribute_values( $slug ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only called after check_admin_referer( 'catazilo_save_attribute' ) in handle_attribute_post().
		$taxonomy = Attribute_Registry::taxonomy( $slug );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return;
		}

		if ( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ) {
			foreach ( wp_unslash( $_POST['values'] ) as $term_id => $name ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$term_id = absint( $term_id );
				$name    = sanitize_text_field( (string) $name );
				if ( ! $term_id ) {
					continue;
				}
				if ( '' === $name ) {
					wp_delete_term( $term_id, $taxonomy );
					continue;
				}
				wp_update_term( $term_id, $taxonomy, array( 'name' => $name ) );
			}
		}

		$lines = preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( wp_unslash( $_POST['new_values'] ?? '' ) ) );
		if ( ! is_array( $lines ) ) {
			return;
		}
		foreach ( $lines as $line ) {
			Attribute_Registry::ensure_term( $taxonomy, $line );
		}
		// phpcs:enable
	}

	/**
	 * Import and export screen.
	 *
	 * @return void
	 */
	public static function render_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import or export products.', 'catazilo' ) );
		}
		include CATAZILO_PATH . 'admin/views/csv-tools.php';
	}

	/**
	 * Settings screen.
	 *
	 * @return void
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'catazilo' ) );
		}
		include CATAZILO_PATH . 'admin/views/settings-screen.php';
	}
}
