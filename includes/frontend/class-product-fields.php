<?php
/**
 * Product data for theme templates and page builders.
 *
 * Custom single product templates (a theme's single-product.php, a Site
 * Editor template, an Elementor Pro Theme Builder "Single" template, ...)
 * own the page. This class gives them Catazilo data without WooCommerce:
 *
 * - [catazilo_field field="sku"]: any builder's shortcode widget.
 * - Block Bindings source "catazilo/product" (WordPress 6.5+): bind core
 *   Paragraph, Heading, Button or Image blocks to a product field.
 * - Elementor dynamic tags (group "Catazilo"): text fields, the featured
 *   image and the gallery images.
 *
 * Empty fields return an empty string, so builders can hide them.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field values and builder integrations.
 */
class Product_Fields {
	/**
	 * Guards the_content against recursion when a description is rendered
	 * inside content that is itself being filtered.
	 *
	 * @var bool
	 */
	private static $rendering = false;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'catazilo_field', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block_bindings' ), 20 );
		add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'register_elementor_tags' ) );
	}

	/**
	 * Field names with labels (used by the shortcode, bindings and Elementor).
	 *
	 * @param bool $text_only Only plain-text fields (no rendered sections).
	 * @return array<string, string>
	 */
	public static function fields( $text_only = false ) {
		$fields = array(
			'title'             => __( 'Title', 'catazilo' ),
			'sku'               => __( 'SKU', 'catazilo' ),
			'brands'            => catazilo_catalog_label( 'vendor' ),
			'categories'        => catazilo_catalog_label( 'collection' ),
			'primary_category'  => __( 'Primary category', 'catazilo' ),
			'tags'              => __( 'Tags', 'catazilo' ),
			'attribute'         => __( 'Attribute (choose below)', 'catazilo' ),
			'short_description' => __( 'Short description', 'catazilo' ),
			'description'       => __( 'Full description', 'catazilo' ),
			'image_url'         => __( 'Featured image URL', 'catazilo' ),
			'permalink'         => __( 'Product URL', 'catazilo' ),
			'quote_url'         => __( 'Quote URL', 'catazilo' ),
			'availability_url'  => __( 'Availability URL', 'catazilo' ),
		);
		if ( ! $text_only ) {
			$fields['specifications'] = __( 'Specifications table', 'catazilo' );
			$fields['gallery']        = __( 'Image gallery', 'catazilo' );
			$fields['actions']        = __( 'Quote / availability buttons', 'catazilo' );
			$fields['contact']        = __( 'Contact details', 'catazilo' );
		}
		return $fields;
	}

	/**
	 * Resolve the product: an explicit ID, else the current post.
	 *
	 * @param mixed $id Product ID or empty.
	 * @return int 0 when it is not a product.
	 */
	public static function product_id( $id = 0 ) {
		$id = absint( $id );
		if ( ! $id ) {
			$id = (int) get_the_ID();
		}
		if ( ! $id && is_singular( catazilo_post_type() ) ) {
			$id = (int) get_queried_object_id();
		}
		// Unpublished, private and password-protected products expose nothing
		// to visitors who cannot see them, whether the ID is explicit or not.
		return ( $id && catazilo_product_content_visible( $id ) ) ? $id : 0;
	}

	/**
	 * Field value as HTML (escaped). '' when the product has no value.
	 *
	 * @param string               $field      Field name (see fields()).
	 * @param int                  $product_id Product ID.
	 * @param array<string, mixed> $args       attribute, separator, link.
	 * @return string
	 */
	public static function html( $field, $product_id, $args = array() ) {
		$product_id = self::product_id( $product_id );
		if ( ! $product_id ) {
			return '';
		}
		$args = wp_parse_args(
			$args,
			array(
				'attribute' => '',
				'separator' => ', ',
				'link'      => false,
			)
		);
		$field = sanitize_key( (string) $field );

		switch ( $field ) {
			case 'brands':
			case 'categories':
			case 'tags':
			case 'attribute':
				$terms = self::terms( $field, $product_id, (string) $args['attribute'] );
				$parts = array();
				foreach ( $terms as $term ) {
					$link    = $args['link'] ? get_term_link( $term ) : '';
					$parts[] = ( $link && ! is_wp_error( $link ) )
						? '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>'
						: esc_html( $term->name );
				}
				return implode( esc_html( (string) $args['separator'] ), $parts );
			case 'primary_category':
				$term = catazilo_primary_category( $product_id );
				if ( ! $term ) {
					return '';
				}
				$link = $args['link'] ? get_term_link( $term ) : '';
				return ( $link && ! is_wp_error( $link ) ) ? '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>' : esc_html( $term->name );
			case 'short_description':
				$excerpt = (string) get_post_field( 'post_excerpt', $product_id );
				if ( '' === trim( wp_strip_all_tags( catazilo_decode_rich_text( $excerpt ) ) ) ) {
					return '';
				}
				return catazilo_format_rich_text( $excerpt );
			case 'description':
				$content = (string) get_post_field( 'post_content', $product_id );
				if ( '' === trim( $content ) || self::$rendering ) {
					return '';
				}
				self::$rendering = true;
				$html            = catazilo_description_html( $content );
				self::$rendering = false;
				return '' !== trim( wp_strip_all_tags( $html, true ) ) || false !== stripos( $html, '<img' ) ? $html : '';
			case 'specifications':
				return self::template( 'product-specifications.php', $product_id, array( 'show_heading' => false ) );
			case 'gallery':
				if ( ! catazilo_get_slide_ids( $product_id ) ) {
					return '';
				}
				return self::template( 'product-gallery.php', $product_id, array( 'layout' => 'editorial' ) );
			case 'actions':
				return self::template( 'partials/product-actions.php', $product_id );
			case 'contact':
				return self::template( 'partials/product-contact.php', $product_id );
			default:
				$value = self::text( $field, $product_id, $args );
				return in_array( $field, array( 'image_url', 'permalink', 'quote_url', 'availability_url' ), true ) ? esc_url( $value ) : esc_html( $value );
		}
	}

	/**
	 * Field value as plain text (unescaped). '' when empty.
	 *
	 * @param string               $field      Field name.
	 * @param int                  $product_id Product ID.
	 * @param array<string, mixed> $args       attribute, separator.
	 * @return string
	 */
	public static function text( $field, $product_id, $args = array() ) {
		$product_id = self::product_id( $product_id );
		if ( ! $product_id ) {
			return '';
		}
		$separator = isset( $args['separator'] ) ? (string) $args['separator'] : ', ';
		switch ( sanitize_key( (string) $field ) ) {
			case 'title':
				return (string) get_the_title( $product_id );
			case 'sku':
				return trim( catazilo_get_sku( $product_id ) );
			case 'brands':
			case 'categories':
			case 'tags':
			case 'attribute':
				return implode( $separator, wp_list_pluck( self::terms( (string) $field, $product_id, (string) ( $args['attribute'] ?? '' ) ), 'name' ) );
			case 'primary_category':
				$term = catazilo_primary_category( $product_id );
				return $term ? (string) $term->name : '';
			case 'short_description':
				return trim( wp_strip_all_tags( catazilo_decode_rich_text( (string) get_post_field( 'post_excerpt', $product_id ) ) ) );
			case 'description':
				return trim( wp_strip_all_tags( strip_shortcodes( catazilo_decode_rich_text( (string) get_post_field( 'post_content', $product_id ) ) ) ) );
			case 'image_url':
				$ids = catazilo_get_slide_ids( $product_id );
				return $ids ? (string) wp_get_attachment_image_url( (int) $ids[0], 'large' ) : '';
			case 'permalink':
				return (string) get_permalink( $product_id );
			case 'quote_url':
				return (string) ( catazilo_get_settings()['quote_url'] ?? '' );
			case 'availability_url':
				return (string) ( catazilo_get_settings()['availability_url'] ?? '' );
		}
		return '';
	}

	/**
	 * Terms for a friendly field name.
	 *
	 * @param string $field      brands, categories, tags or attribute.
	 * @param int    $product_id Product ID.
	 * @param string $attribute  Attribute slug for "attribute".
	 * @return \WP_Term[]
	 */
	private static function terms( $field, $product_id, $attribute = '' ) {
		switch ( $field ) {
			case 'brands':
				return catazilo_get_brands( $product_id );
			case 'categories':
				return catazilo_get_product_categories( $product_id );
			case 'tags':
				return catazilo_get_product_tags( $product_id );
			case 'attribute':
				$slug = sanitize_title( $attribute );
				if ( '' === $slug || ! Attribute_Registry::get( $slug ) ) {
					return array();
				}
				$terms = get_the_terms( $product_id, Attribute_Registry::taxonomy( $slug ) );
				return ( $terms && ! is_wp_error( $terms ) ) ? $terms : array();
		}
		return array();
	}

	/**
	 * Render a plugin template part for one product (loads its CSS/JS).
	 *
	 * @param string               $template   Relative template.
	 * @param int                  $product_id Product ID.
	 * @param array<string, mixed> $args       Extra arguments.
	 * @return string
	 */
	private static function template( $template, $product_id, $args = array() ) {
		$html = trim( catazilo_get_template_html( $template, array_merge( array( 'product_id' => $product_id ), $args ) ) );
		if ( '' === $html ) {
			return '';
		}
		catazilo_enqueue_frontend( 'product-gallery.php' === $template, false );
		return '<div class="catazilo-field catazilo-field--' . esc_attr( sanitize_html_class( basename( $template, '.php' ) ) ) . '">' . $html . '</div>';
	}

	/**
	 * [catazilo_field field="sku" id="" attribute="" separator=", " link="no" before="" after=""].
	 *
	 * before/after are printed only when the field has a value, so labels
	 * disappear together with empty fields.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'field'     => 'title',
				'id'        => 0,
				'attribute' => '',
				'separator' => ', ',
				'link'      => 'no',
				'before'    => '',
				'after'     => '',
			),
			$atts,
			'catazilo_field'
		);
		$html = self::html(
			$atts['field'],
			$atts['id'],
			array(
				'attribute' => $atts['attribute'],
				'separator' => $atts['separator'],
				'link'      => in_array( strtolower( (string) $atts['link'] ), array( '1', 'yes', 'true' ), true ),
			)
		);
		if ( '' === trim( (string) $html ) ) {
			return '';
		}
		// before/after are short labels ("SKU: "): inline formatting only.
		return wp_kses( (string) $atts['before'], self::label_html() ) . $html . wp_kses( (string) $atts['after'], self::label_html() );
	}

	/**
	 * Markup allowed in the before/after attributes of [catazilo_field].
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function label_html() {
		return array(
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
			'span'   => array( 'class' => true ),
		);
	}

	/**
	 * Block Bindings source: {"source":"catazilo/product","args":{"key":"sku"}}.
	 * Attribute values: {"key":"attribute","attribute":"thickness"}.
	 *
	 * @return void
	 */
	public static function register_block_bindings() {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}
		register_block_bindings_source(
			'catazilo/product',
			array(
				'label'              => __( 'Catazilo product', 'catazilo' ),
				'get_value_callback' => array( __CLASS__, 'binding_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * Block Bindings value.
	 *
	 * @param array<string, mixed> $source_args    Binding arguments.
	 * @param \WP_Block            $block_instance Block.
	 * @return string|null
	 */
	public static function binding_value( $source_args, $block_instance ) {
		$key = isset( $source_args['key'] ) ? sanitize_key( (string) $source_args['key'] ) : '';
		if ( '' === $key || ! isset( self::fields( true )[ $key ] ) ) {
			return null;
		}
		$id    = isset( $block_instance->context['postId'] ) ? (int) $block_instance->context['postId'] : 0;
		$value = self::text( $key, $id, array( 'attribute' => (string) ( $source_args['attribute'] ?? '' ) ) );
		return '' === $value ? null : $value;
	}

	/**
	 * Elementor dynamic tags (Elementor Pro shows them in the Theme Builder).
	 *
	 * @param object $manager Elementor dynamic tags manager.
	 * @return void
	 */
	public static function register_elementor_tags( $manager ) {
		if ( ! is_object( $manager ) || ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) || ! class_exists( '\Elementor\Core\DynamicTags\Data_Tag' ) ) {
			return;
		}
		require_once CATAZILO_PATH . 'includes/integrations/class-elementor-tags.php';
		if ( method_exists( $manager, 'register_group' ) ) {
			$manager->register_group( 'catazilo', array( 'title' => __( 'Catazilo', 'catazilo' ) ) );
		}
		foreach ( array( Elementor_Product_Field_Tag::class, Elementor_Product_Image_Tag::class, Elementor_Product_Gallery_Tag::class ) as $class ) {
			if ( method_exists( $manager, 'register' ) ) {
				$manager->register( new $class() );
			} elseif ( method_exists( $manager, 'register_tag' ) ) {
				$manager->register_tag( $class );
			}
		}
	}
}
