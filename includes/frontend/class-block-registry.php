<?php
/**
 * Gutenberg blocks.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers catalog blocks and internal template blocks.
 */
class Block_Registry {
	/**
	 * Content blocks (blocks/{name}/block.json), registered as catazilo/{name}.
	 */
	const CONTENT_BLOCKS = array( 'products-grid', 'product-categories', 'single-product', 'featured-products' );

	/**
	 * Internal template blocks used by the plugin's block templates.
	 */
	const TEMPLATE_BLOCKS = array( 'catalog-single', 'catalog-archive' );

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ), 10, 2 );
	}

	/**
	 * Register blocks from block.json plus internal template blocks.
	 *
	 * @return void
	 */
	public static function register() {
		$blocks = array(
			'products-grid'      => array( __CLASS__, 'render_products' ),
			'product-categories' => array( __CLASS__, 'render_categories' ),
			'single-product'     => array( __CLASS__, 'render_single' ),
			'featured-products'  => array( __CLASS__, 'render_featured' ),
		);

		wp_register_script(
			'catazilo-blocks',
			CATAZILO_URL . 'assets/js/block-editor.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-block-editor',
				'wp-components',
				'wp-server-side-render',
				'wp-data',
				'wp-i18n',
				'wp-api-fetch',
				'wp-html-entities',
			),
			CATAZILO_VERSION,
			true
		);

		wp_localize_script(
			'catazilo-blocks',
			'cataziloBlocks',
			array(
				'sorts'            => catazilo_sort_options(),
				'postType'         => catazilo_post_type(),
				'categoryTaxonomy' => catazilo_taxonomy( 'category' ),
			)
		);

		wp_set_script_translations( 'catazilo-blocks', 'catazilo' );

		foreach ( $blocks as $dir => $callback ) {
			register_block_type(
				CATAZILO_PATH . 'blocks/' . $dir,
				array(
					'render_callback' => $callback,
				)
			);
		}

		register_block_type(
			'catazilo/catalog-single',
			array(
				'api_version'     => 3,
				'title'           => __( 'Product Page Layout', 'catazilo' ),
				'category'        => 'catazilo',
				'uses_context'    => array( 'postId', 'postType' ),
				'supports'        => array(
					'inserter' => false,
					'html'     => false,
				),
				'editor_script'   => 'catazilo-blocks',
				'render_callback' => array( __CLASS__, 'render_catalog_single' ),
			)
		);

		register_block_type(
			'catazilo/catalog-archive',
			array(
				'api_version'     => 3,
				'title'           => __( 'Product Catalog Layout', 'catazilo' ),
				'category'        => 'catazilo',
				'supports'        => array(
					'inserter' => false,
					'html'     => false,
				),
				'editor_script'   => 'catazilo-blocks',
				'render_callback' => array( __CLASS__, 'render_catalog_archive' ),
			)
		);

		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	/**
	 * Enqueue the shared block editor script.
	 *
	 * @return void
	 */
	public static function editor_assets() {
		if ( catazilo_flag( 'enable_css' ) ) {
			catazilo_register_frontend_assets();
			wp_enqueue_style( 'catazilo-frontend' );
			wp_enqueue_style( 'catazilo-gallery' );
		}
	}

	/**
	 * Custom block category.
	 *
	 * @param array<int, array<string, mixed>> $categories Categories.
	 * @param \WP_Block_Editor_Context|mixed   $context    Editor context.
	 * @return array<int, array<string, mixed>>
	 */
	public static function category( $categories, $context ) {
		unset( $context );
		$categories[] = array(
			'slug'  => 'catazilo',
			'title' => __( 'Catazilo', 'catazilo' ),
			'icon'  => 'portfolio',
		);
		return $categories;
	}

	/**
	 * Products grid block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render_products( $attributes ) {
		catazilo_enqueue_frontend( false, ! empty( $attributes['showToolbar'] ) );
		$settings = catazilo_get_settings();
		$query    = Catalog_Query::query(
			array(
				'limit'    => absint( $attributes['limit'] ?? 12 ),
				'category' => sanitize_title( (string) ( $attributes['category'] ?? '' ) ),
				'orderby'  => sanitize_key( (string) ( $attributes['orderby'] ?? '' ) ),
			)
		);

		$html = Product_Presenter::grid(
			$query,
			array(
				'columns'       => absint( $attributes['columns'] ?? 3 ),
				'show_image'    => ! isset( $attributes['showImage'] ) || $attributes['showImage'],
				'show_excerpt'  => ! isset( $attributes['showExcerpt'] ) || $attributes['showExcerpt'],
				'show_category' => ! isset( $attributes['showCategory'] ) || $attributes['showCategory'],
				'show_toolbar'  => ! empty( $attributes['showToolbar'] ),
			)
		);
		unset( $settings );

		return self::wrap( $html );
	}

	/**
	 * Categories block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render_categories( $attributes ) {
		catazilo_enqueue_frontend();
		$html = Product_Presenter::categories(
			array(
				'parent'        => sanitize_text_field( (string) ( $attributes['parent'] ?? '' ) ),
				'show_children' => ! isset( $attributes['showChildren'] ) || $attributes['showChildren'],
				'show_image'    => ! isset( $attributes['showImage'] ) || $attributes['showImage'],
				'show_count'    => ! isset( $attributes['showCount'] ) || $attributes['showCount'],
				'columns'       => absint( $attributes['columns'] ?? 3 ),
			)
		);
		return self::wrap( $html );
	}

	/**
	 * Single product block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render_single( $attributes ) {
		catazilo_enqueue_frontend();
		$html = Product_Presenter::single_embed( absint( $attributes['productId'] ?? 0 ) );
		return self::wrap( $html );
	}

	/**
	 * Featured products block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render_featured( $attributes ) {
		catazilo_enqueue_frontend();
		$ids   = isset( $attributes['ids'] ) && is_array( $attributes['ids'] ) ? $attributes['ids'] : array();
		$query = Catalog_Query::query( array( 'ids' => $ids ) );
		$html  = Product_Presenter::grid(
			$query,
			array(
				'columns'       => absint( $attributes['columns'] ?? 3 ),
				'show_image'    => ! isset( $attributes['showImage'] ) || $attributes['showImage'],
				'show_excerpt'  => ! empty( $attributes['showExcerpt'] ),
				'show_category' => ! empty( $attributes['showCategory'] ),
			)
		);
		return self::wrap( $html );
	}

	/**
	 * Block template: single product.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner content.
	 * @param \WP_Block|null       $block      Block instance.
	 * @return string
	 */
	public static function render_catalog_single( $attributes, $content = '', $block = null ) {
		unset( $attributes, $content );
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! is_singular( catazilo_post_type() ) ) {
			return '<p class="catazilo-editor-placeholder">' . esc_html__( 'The product page layout is displayed on a single product.', 'catazilo' ) . '</p>';
		}

		$post_id = 0;
		if ( $block instanceof \WP_Block && ! empty( $block->context['postId'] ) ) {
			$post_id = absint( $block->context['postId'] );
		}
		if ( ! $post_id ) {
			$post_id = get_queried_object_id();
		}

		$post = get_post( $post_id );
		if ( ! $post || catazilo_post_type() !== $post->post_type ) {
			return '';
		}

		$previous = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		catazilo_enqueue_frontend( true, false );
		$html = catazilo_get_template_html( 'partials/single-content.php', array( 'product_id' => $post_id ) );
		wp_reset_postdata();
		if ( $previous instanceof \WP_Post ) {
			$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $previous );
		}
		return $html;
	}

	/**
	 * Block template: archives and taxonomies.
	 *
	 * @return string
	 */
	public static function render_catalog_archive() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! ( is_post_type_archive( catazilo_post_type() ) || is_tax( catazilo_taxonomy( 'category' ) ) || is_tax( catazilo_taxonomy( 'tag' ) ) ) ) {
			return '<p class="catazilo-editor-placeholder">' . esc_html__( 'The product catalog layout is displayed on catalog and category pages.', 'catazilo' ) . '</p>';
		}

		catazilo_enqueue_frontend( false, true );
		return catazilo_get_template_html( 'partials/archive-content.php' );
	}

	/**
	 * Wrap dynamic block HTML with the standard block wrapper when available.
	 *
	 * @param string $html Inner HTML.
	 * @return string
	 */
	private static function wrap( $html ) {
		if ( function_exists( 'get_block_wrapper_attributes' ) ) {
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'catazilo-block' ) ) . '>' . $html . '</div>';
		}
		return '<div class="catazilo-block">' . $html . '</div>';
	}
}
