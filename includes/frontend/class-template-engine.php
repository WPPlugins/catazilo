<?php
/**
 * Template loading and theme overrides.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads plugin templates with theme override support.
 */
class Template_Engine {
	/**
	 * Whether the current single product page is rendered by a template the
	 * theme or a page builder owns (null until template_include has run).
	 *
	 * @var bool|null
	 */
	private static $custom_single = null;

	/**
	 * Whether a theme/builder-owned single template uses Catazilo output
	 * (shortcodes, blocks or template functions) and so needs its CSS/JS.
	 *
	 * @var bool
	 */
	private static $custom_uses_plugin = false;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
		add_filter( 'single_template_hierarchy', array( __CLASS__, 'single_hierarchy' ) );
		add_action( 'init', array( __CLASS__, 'register_block_templates' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_enqueue_scripts', 'catazilo_print_design_css', 99 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_head', array( __CLASS__, 'schema' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'document_title' ) );
	}

	/**
	 * Choose the frontend template.
	 *
	 * Single products follow the WordPress template hierarchy first: a page
	 * builder template, a theme block template, then single-product.php or
	 * single-{post type}.php from the child theme, then the parent theme.
	 * Without one, the Catazilo layout is used: {theme}/catazilo/ copies
	 * (optional), the registered block template on block themes, or the
	 * plugin's templates/ file.
	 *
	 * @param string $template Current template.
	 * @return string
	 */
	public static function template_include( $template ) {
		$map = array();

		if ( is_singular( catazilo_post_type() ) ) {
			// A single product template owned by the theme or a page builder
			// renders the whole page; the plugin adds nothing to it.
			$custom = self::custom_single_template( (string) $template );
			self::$custom_single = '' !== $custom;
			if ( self::$custom_single ) {
				return $custom;
			}
			$map = array(
				'file' => 'single-product.php',
				'slug' => 'single-' . catazilo_post_type(),
			);
		} elseif ( is_tax( catazilo_taxonomy( 'category' ) ) ) {
			$map = array(
				'file'      => 'taxonomy-product-category.php',
				'slug'      => 'taxonomy-' . catazilo_taxonomy( 'category' ),
				'force_php' => true,
			);
		} elseif ( is_tax( catazilo_taxonomy( 'tag' ) ) ) {
			$map = array(
				'file' => 'taxonomy-product-tag.php',
				'slug' => 'taxonomy-' . catazilo_taxonomy( 'tag' ),
			);
		} elseif ( is_post_type_archive( catazilo_post_type() ) ) {
			$map = array(
				'file' => 'archive-product.php',
				'slug' => 'archive-' . catazilo_post_type(),
			);
		}

		if ( ! $map ) {
			return $template;
		}

		$override = locate_template( self::override_paths( $map['file'] ) );
		if ( $override ) {
			return $override;
		}

		if ( empty( $map['force_php'] ) && wp_is_block_theme() && function_exists( 'register_block_template' ) && class_exists( '\WP_Block_Templates_Registry' ) ) {
			$registered = \WP_Block_Templates_Registry::get_instance()->get_by_slug( $map['slug'] );
			// Single products: keep the block template only when it is the
			// Catazilo one (another plugin's "single-product" template, for
			// example WooCommerce's, must not render these products).
			if ( $registered && ( 'single-product.php' !== $map['file'] || self::current_block_template_is_plugin() ) ) {
				return $template;
			}
		}

		$plugin = self::locate( $map['file'] );
		return $plugin ? $plugin : $template;
	}

	/**
	 * Theme override candidates: {theme}/catazilo/.
	 *
	 * @param string $template Relative template name.
	 * @return string[]
	 */
	private static function override_paths( $template ) {
		return array( 'catazilo/' . $template );
	}

	/**
	 * Native theme template names for a single product, in priority order.
	 * locate_template() checks the child theme, then the parent theme, for
	 * each name in turn.
	 *
	 * @return string[]
	 */
	private static function theme_single_names() {
		$post = get_queried_object();
		$type = catazilo_post_type();
		$names = array();
		if ( $post instanceof \WP_Post && '' !== (string) $post->post_name ) {
			$names[] = 'single-' . $type . '-' . $post->post_name . '.php';
		}
		$names[] = 'single-product.php';
		$names[] = 'single-' . $type . '.php';

		/**
		 * Filters the theme template names used for a single product, highest
		 * priority first. Return an empty array to always use the Catazilo
		 * layout (or the {theme}/catazilo/ override).
		 *
		 * @param string[] $names Template file names, relative to the theme.
		 */
		$names = apply_filters( 'catazilo_theme_single_templates', $names );
		return array_values( array_filter( array_map( 'strval', (array) $names ) ) );
	}

	/**
	 * The template that renders this single product when the theme or a page
	 * builder provides one, or '' to use the Catazilo layout.
	 *
	 * Priority: a page-builder template with matching display conditions,
	 * a theme block template (Site Editor), then a native PHP template from the
	 * child theme, then the parent theme. {theme}/catazilo/single-product.php
	 * keeps working as a Catazilo layout override (see template_include()).
	 *
	 * @param string $template Template chosen by WordPress and other plugins.
	 * @return string
	 */
	private static function custom_single_template( $template ) {
		$custom = '';

		$builder = self::builder_single_template( $template );
		if ( '' !== $builder ) {
			$custom = $builder;
		} elseif ( self::current_block_template_is_theme_single() ) {
			// WordPress already resolved a theme or Site Editor template
			// (single-product.html, single-{post type}.html, ...).
			$custom                   = $template;
			self::$custom_uses_plugin = self::uses_plugin_output( (string) ( $GLOBALS['_wp_current_template_content'] ?? '' ) );
		} else {
			$names = self::theme_single_names();
			$found = $names ? locate_template( $names ) : '';
			if ( $found ) {
				$custom = $found;
				// Only a template that calls Catazilo output gets its CSS/JS.
				self::$custom_uses_plugin = self::uses_plugin_output( (string) file_get_contents( $found ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			}
		}

		/**
		 * Filters the theme- or builder-owned single product template. Return
		 * '' to use the Catazilo layout, or a template path to use instead.
		 *
		 * @param string $custom   Custom template path, or ''.
		 * @param string $template Template chosen by WordPress and other plugins.
		 */
		$custom = (string) apply_filters( 'catazilo_custom_single_template', $custom, $template );
		return ( '' !== $custom && file_exists( $custom ) ) ? $custom : '';
	}

	/**
	 * A page-builder single template for this product, or ''.
	 *
	 * - Elementor Pro Theme Builder: a "Single" template whose display
	 *   conditions match. Elementor either replaced the template already or
	 *   prints it through the theme's elementor_theme_do_location('single').
	 * - Other builders (Beaver Themer, Oxygen, Breakdance, ...) choose their
	 *   template through template_include before Catazilo (priority 99):
	 *   a template file from outside the theme and outside WordPress core is
	 *   theirs and is kept.
	 *
	 * @param string $template Template chosen so far.
	 * @return string
	 */
	private static function builder_single_template( $template ) {
		$elementor = self::elementor_single_documents();
		if ( $elementor ) {
			self::$custom_uses_plugin = false;
			foreach ( $elementor as $document_id ) {
				if ( self::uses_plugin_output( (string) get_post_meta( $document_id, '_elementor_data', true ) ) ) {
					self::$custom_uses_plugin = true;
				}
			}
			return $template;
		}

		$path = wp_normalize_path( (string) $template );
		if ( '' === $path || ! file_exists( $path ) ) {
			return '';
		}
		$own_roots = array(
			wp_normalize_path( get_stylesheet_directory() ),
			wp_normalize_path( get_template_directory() ),
			wp_normalize_path( ABSPATH . WPINC ),
			wp_normalize_path( CATAZILO_PATH ),
		);
		foreach ( $own_roots as $root ) {
			if ( '' !== $root && 0 === strpos( $path, trailingslashit( $root ) ) ) {
				return '';
			}
		}
		// A path elsewhere (another plugin's template) was set on purpose.
		self::$custom_uses_plugin = true; // Unknown content: keep the styles available.
		return $template;
	}

	/**
	 * Elementor Pro Theme Builder "single" documents that apply here.
	 *
	 * @return int[]
	 */
	private static function elementor_single_documents() {
		if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			return array();
		}
		try {
			$module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
			if ( ! method_exists( $module, 'get_conditions_manager' ) ) {
				return array();
			}
			$manager = $module->get_conditions_manager();
			if ( ! is_object( $manager ) || ! method_exists( $manager, 'get_documents_for_location' ) ) {
				return array();
			}
			$documents = (array) $manager->get_documents_for_location( 'single' );
		} catch ( \Throwable $e ) {
			return array();
		}
		$ids = array();
		foreach ( $documents as $key => $document ) {
			if ( is_object( $document ) && method_exists( $document, 'get_main_id' ) ) {
				$ids[] = (int) $document->get_main_id();
			} elseif ( is_numeric( $key ) ) {
				$ids[] = (int) $key;
			}
		}
		return array_values( array_filter( $ids ) );
	}

	/**
	 * Whether WordPress resolved a block template from the active theme or
	 * the Site Editor for this product (single-product, single-{post type}...).
	 * The Catazilo template and other plugins' templates do not count.
	 *
	 * @return bool
	 */
	private static function current_block_template_is_theme_single() {
		if ( ! wp_is_block_theme() ) {
			return false;
		}
		$id = (string) ( $GLOBALS['_wp_current_template_id'] ?? '' );
		if ( '' === $id || false === strpos( $id, '//' ) ) {
			return false;
		}
		list( $theme, $slug ) = explode( '//', $id, 2 );
		if ( ! in_array( $theme, array( get_stylesheet(), get_template() ), true ) ) {
			return false;
		}
		// Generic fallbacks (single, singular, index) are not product templates.
		if ( 0 !== strpos( $slug, 'single-' ) ) {
			return false;
		}
		// The Catazilo template customized in the Site Editor is still the
		// Catazilo layout: it renders the catalog-single block.
		$content = (string) ( $GLOBALS['_wp_current_template_content'] ?? '' );
		if ( 'single-' . catazilo_post_type() === $slug && self::uses_plugin_output( $content ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the resolved block template is the Catazilo one.
	 *
	 * @return bool
	 */
	private static function current_block_template_is_plugin() {
		$id = (string) ( $GLOBALS['_wp_current_template_id'] ?? '' );
		if ( '' === $id ) {
			return true; // Not resolved by core: keep the previous behavior.
		}
		if ( 0 === strpos( $id, 'catazilo//' ) ) {
			return true;
		}
		$content = (string) ( $GLOBALS['_wp_current_template_content'] ?? '' );
		return false !== strpos( $content, 'catazilo/catalog-single' );
	}

	/**
	 * Whether template content uses Catazilo blocks or shortcodes.
	 *
	 * @param string $content Template content.
	 * @return bool
	 */
	private static function uses_plugin_output( $content ) {
		$content = (string) $content;
		if ( '' === $content ) {
			return false;
		}
		// Plain fields ([catazilo_field field="sku"], block bindings, dynamic
		// tags) need no plugin CSS. Plugin blocks, catalog shortcodes, template
		// functions and the rendered field sections do.
		$pattern = '/<!--\s*wp:catazilo\/|\[catazilo(?!_field)|catazilo_(?:get_template|render_|enqueue_frontend)|field\s*=\s*\\\\?["\']?(?:gallery|specifications|actions|contact)\b/i';
		return 1 === preg_match( $pattern, $content );
	}

	/**
	 * Add single-product to the template hierarchy of Catazilo products,
	 * so WordPress itself finds a theme's single-product.php or a Site Editor
	 * single-product.html template (child theme first, then parent theme).
	 *
	 * @param string[] $templates Template candidates.
	 * @return string[]
	 */
	public static function single_hierarchy( $templates ) {
		if ( ! is_singular( catazilo_post_type() ) || in_array( 'single-product.php', (array) $templates, true ) ) {
			return $templates;
		}
		$templates = array_values( (array) $templates );
		$generic   = 'single-' . catazilo_post_type() . '.php';
		$position  = array_search( $generic, $templates, true );
		array_splice( $templates, false === $position ? max( 0, count( $templates ) - 1 ) : (int) $position, 0, array( 'single-product.php' ) );
		return $templates;
	}

	/**
	 * Whether the current single product is rendered by a theme- or
	 * builder-owned template instead of the Catazilo layout.
	 *
	 * @return bool
	 */
	public static function is_custom_single() {
		return true === self::$custom_single;
	}

	/**
	 * Locate a template inside the plugin.
	 *
	 * @param string $template Relative template name.
	 * @return string
	 */
	public static function locate( $template ) {
		$template = ltrim( str_replace( '\\', '/', (string) $template ), '/' );
		if ( '' === $template || str_contains( $template, '..' ) ) {
			return '';
		}
		if ( ! str_ends_with( $template, '.php' ) ) {
			$template .= '.php';
		}

		// A theme copy replaces the plugin template of the same relative path.
		$theme  = locate_template( self::override_paths( $template ) );
		$plugin = $theme ? $theme : CATAZILO_PATH . 'templates/' . $template;

		/**
		 * Filters the absolute path of a plugin template.
		 *
		 * @param string $plugin   Plugin template path.
		 * @param string $template Relative template name.
		 */
		$plugin = apply_filters( 'catazilo_locate_template', $plugin, $template );

		return ( is_string( $plugin ) && file_exists( $plugin ) ) ? $plugin : '';
	}

	/**
	 * Include a template with a local $args array.
	 *
	 * @param string               $template Relative template name.
	 * @param array<string, mixed> $args     Template arguments.
	 * @return void
	 */
	public static function render( $template, $args = array() ) {
		$path = self::locate( $template );
		if ( ! $path ) {
			return;
		}
		include $path;
	}

	/**
	 * Register block templates so block themes keep their header and footer.
	 *
	 * @return void
	 */
	public static function register_block_templates() {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		$theme   = get_stylesheet();
		$header  = '<!-- wp:template-part ' . wp_json_encode(
			array(
				'slug'    => 'header',
				'theme'   => $theme,
				'tagName' => 'header',
			)
		) . ' /-->';
		$footer  = '<!-- wp:template-part ' . wp_json_encode(
			array(
				'slug'    => 'footer',
				'theme'   => $theme,
				'tagName' => 'footer',
			)
		) . ' /-->';
		$wrap_open = '<!-- wp:group {"tagName":"main","layout":{"type":"default"}} --><main class="wp-block-group catazilo-main">';
		$wrap_close = '</main><!-- /wp:group -->';

		$templates = array(
			'single-' . catazilo_post_type() => array(
				'title'   => __( 'Single Product', 'catazilo' ),
				'content' => $header . $wrap_open . '<!-- wp:catazilo/catalog-single /-->' . $wrap_close . $footer,
			),
			'archive-' . catazilo_post_type() => array(
				'title'   => __( 'Product Catalog', 'catazilo' ),
				'content' => $header . $wrap_open . '<!-- wp:catazilo/catalog-archive /-->' . $wrap_close . $footer,
			),
			'taxonomy-' . catazilo_taxonomy( 'category' ) => array(
				'title'   => __( 'Product Collection', 'catazilo' ),
				'content' => $header . $wrap_open . '<!-- wp:catazilo/catalog-archive /-->' . $wrap_close . $footer,
			),
			'taxonomy-' . catazilo_taxonomy( 'tag' ) => array(
				'title'   => __( 'Product Tag', 'catazilo' ),
				'content' => $header . $wrap_open . '<!-- wp:catazilo/catalog-archive /-->' . $wrap_close . $footer,
			),
		);

		foreach ( $templates as $slug => $template ) {
			register_block_template(
				'catazilo//' . $slug,
				array(
					'title'       => $template['title'],
					'description' => __( 'Catazilo catalog template.', 'catazilo' ),
					'content'     => $template['content'],
				)
			);
		}
	}

	/**
	 * Load frontend assets on catalog screens and when a page contains catalog blocks or shortcodes.
	 *
	 * @return void
	 */
	public static function enqueue() {
		// A theme- or builder-owned single template gets the plugin's CSS/JS only
		// when it uses Catazilo output; otherwise the theme styles the page.
		$gallery = is_singular( catazilo_post_type() ) && ( ! self::is_custom_single() || self::$custom_uses_plugin );
		$filters = is_post_type_archive( catazilo_post_type() ) || is_tax( catazilo_taxonomy( 'category' ) ) || is_tax( catazilo_taxonomy( 'tag' ) );
		$content = is_singular() ? (string) get_post_field( 'post_content', get_queried_object_id() ) : '';
		$embedded = $content && self::has_catalog_content( $content );

		if ( $gallery || $filters || $embedded ) {
			catazilo_enqueue_frontend( $gallery || $embedded, $filters || $embedded );
		}
	}

	/**
	 * Whether content embeds a catalog shortcode or block.
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function has_catalog_content( $content ) {
		foreach ( Shortcode_Registry::TAGS as $tag ) {
			if ( has_shortcode( $content, $tag ) ) {
				return true;
			}
		}
		foreach ( Block_Registry::CONTENT_BLOCKS as $block ) {
			if ( has_block( 'catazilo/' . $block, $content ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add catalog body classes.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( is_singular( catazilo_post_type() ) ) {
			$classes[] = 'catazilo-single-page';
			if ( self::is_custom_single() ) {
				$classes[] = 'catazilo-custom-template';
			}
		}
		if ( is_post_type_archive( catazilo_post_type() ) || is_tax( catazilo_taxonomy( 'category' ) ) || is_tax( catazilo_taxonomy( 'tag' ) ) ) {
			$classes[] = 'catazilo-catalog-page';
		}
		return $classes;
	}

	/**
	 * Use the configured catalog title.
	 *
	 * @param array<string, string> $parts Title parts.
	 * @return array<string, string>
	 */
	public static function document_title( $parts ) {
		if ( is_post_type_archive( catazilo_post_type() ) ) {
			$parts['title'] = catazilo_get_settings()['archive_title'];
		}
		return $parts;
	}

	/**
	 * Product schema without offers or prices.
	 *
	 * @return void
	 */
	public static function schema() {
		if ( ! is_singular( catazilo_post_type() ) ) {
			return;
		}

		$product_id = get_queried_object_id();
		if ( ! catazilo_product_content_visible( $product_id ) ) {
			return;
		}
		$enabled    = ! catazilo_seo_plugin_active();

		/**
		 * Filters whether the plugin prints product schema.
		 *
		 * @param bool $enabled    Whether schema should print.
		 * @param int  $product_id Product ID.
		 */
		if ( ! apply_filters( 'catazilo_output_schema', $enabled, $product_id ) ) {
			return;
		}

		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Product',
			'name'     => get_the_title( $product_id ),
			'url'      => get_permalink( $product_id ),
		);

		$description = get_the_excerpt( $product_id );
		if ( ! $description ) {
			$description = get_post_field( 'post_content', $product_id );
		}
		$description = wp_strip_all_tags( (string) $description );
		if ( '' !== $description ) {
			$data['description'] = wp_html_excerpt( $description, 300, '…' );
		}

		$images = array();
		foreach ( catazilo_get_slide_ids( $product_id ) as $attachment_id ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'large' );
			if ( $url ) {
				$images[] = $url;
			}
		}
		if ( $images ) {
			$data['image'] = $images;
		}

		/**
		 * Filters product schema. Do not add offers or prices.
		 *
		 * @param array<string, mixed> $data       Schema data.
		 * @param int                  $product_id Product ID.
		 */
		$data = apply_filters( 'catazilo_schema_data', $data, $product_id );
		unset( $data['offers'], $data['price'], $data['priceCurrency'] );

		// JSON_HEX_TAG / JSON_HEX_AMP encode the characters < > & as unicode escapes, so text in a
		// product (for example a title containing "<script>") can never form markup
		// inside the script element, and WordPress accepts the tag.
		wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) );
	}

	/**
	 * Open the theme document around plugin content.
	 *
	 * @return void
	 */
	public static function document_open() {
		if ( wp_is_block_theme() ) {
			?>
			<!DOCTYPE html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>" />
				<?php wp_head(); ?>
			</head>
			<body <?php body_class(); ?>>
			<?php
			wp_body_open();
			if ( function_exists( 'block_header_area' ) ) {
				block_header_area();
			}
			echo '<main id="primary" class="catazilo-main">';
			return;
		}

		get_header();
		echo '<main id="primary" class="site-main catazilo-main">';
	}

	/**
	 * Close the theme document around plugin content.
	 *
	 * @return void
	 */
	public static function document_close() {
		echo '</main>';
		if ( wp_is_block_theme() ) {
			if ( function_exists( 'block_footer_area' ) ) {
				block_footer_area();
			}
			wp_footer();
			echo '</body></html>';
			return;
		}
		get_footer();
	}
}
