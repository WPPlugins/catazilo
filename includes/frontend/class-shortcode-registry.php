<?php
/**
 * Catalog shortcodes.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcodes for themes and page builders that do not use blocks.
 */
class Shortcode_Registry {
	/**
	 * Catalog shortcode tags. [catazilo] (the full catalog) is registered by Catalog_Shortcode;
	 */
	const TAGS = array( 'catazilo', 'catazilo_products', 'catazilo_product', 'catazilo_featured_products', 'catazilo_categories' );

	/**
	 * Register shortcodes.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'catazilo_products', array( __CLASS__, 'products' ) );
		add_shortcode( 'catazilo_categories', array( __CLASS__, 'categories' ) );
		add_shortcode( 'catazilo_product', array( __CLASS__, 'product' ) );
		add_shortcode( 'catazilo_featured_products', array( __CLASS__, 'featured' ) );
	}

	/**
	 * [catazilo_products]
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function products( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'         => 0,
				'columns'       => 0,
				'category'      => '',
				'tag'           => '',
				'orderby'       => '',
				'show_image'    => '',
				'show_excerpt'  => '',
				'show_category' => '',
				'show_toolbar'  => '0',
				'layout'        => '',
			),
			$atts,
			'catazilo_products'
		);

		catazilo_enqueue_frontend( false, '1' === $atts['show_toolbar'] );

		$settings = catazilo_get_settings();
		$query    = Catalog_Query::query(
			array(
				'limit'    => absint( $atts['limit'] ),
				'category' => sanitize_title( $atts['category'] ),
				'tag'      => sanitize_title( $atts['tag'] ),
				'orderby'  => sanitize_key( $atts['orderby'] ),
			)
		);

		return Product_Presenter::grid(
			$query,
			array(
				'columns'       => absint( $atts['columns'] ),
				'show_image'    => self::bool_attr( $atts['show_image'], true ),
				'show_excerpt'  => self::bool_attr( $atts['show_excerpt'], (bool) $settings['show_card_excerpt'] ),
				'show_category' => self::bool_attr( $atts['show_category'], (bool) $settings['show_card_category'] ),
				'show_toolbar'  => '1' === $atts['show_toolbar'],
				'card_style'    => sanitize_key( $atts['layout'] ),
			)
		);
	}

	/**
	 * [catazilo_categories]
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function categories( $atts ) {
		$atts = shortcode_atts(
			array(
				'parent'        => '',
				'show_children' => '1',
				'show_image'    => '1',
				'show_count'    => '1',
				'columns'       => 0,
				'hide_empty'    => '0',
			),
			$atts,
			'catazilo_categories'
		);

		catazilo_enqueue_frontend();

		return Product_Presenter::categories(
			array(
				'parent'        => sanitize_text_field( $atts['parent'] ),
				'show_children' => '1' === $atts['show_children'],
				'show_image'    => '1' === $atts['show_image'],
				'show_count'    => '1' === $atts['show_count'],
				'columns'       => absint( $atts['columns'] ),
				'hide_empty'    => '1' === $atts['hide_empty'],
			)
		);
	}

	/**
	 * [catazilo_product id="123"]
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function product( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'           => 0,
				'show_image'   => '1',
				'show_excerpt' => '1',
				'show_specs'   => '1',
			),
			$atts,
			'catazilo_product'
		);

		catazilo_enqueue_frontend( false );

		return Product_Presenter::single_embed(
			absint( $atts['id'] ),
			array(
				'show_image'   => '1' === $atts['show_image'],
				'show_excerpt' => '1' === $atts['show_excerpt'],
				'show_specs'   => '1' === $atts['show_specs'],
			)
		);
	}

	/**
	 * [catazilo_featured_products ids="1,2,3"]
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function featured( $atts ) {
		$atts = shortcode_atts(
			array(
				'ids'           => '',
				'columns'       => 0,
				'show_image'    => '1',
				'show_excerpt'  => '',
				'show_category' => '',
				'layout'        => '',
			),
			$atts,
			'catazilo_featured_products'
		);

		catazilo_enqueue_frontend();
		$settings = catazilo_get_settings();
		$ids      = catazilo_sanitize_id_list( $atts['ids'] );
		$query    = Catalog_Query::query(
			array(
				'ids' => $ids,
			)
		);

		return Product_Presenter::grid(
			$query,
			array(
				'columns'       => absint( $atts['columns'] ),
				'show_image'    => '1' === $atts['show_image'],
				'show_excerpt'  => self::bool_attr( $atts['show_excerpt'], (bool) $settings['show_card_excerpt'] ),
				'show_category' => self::bool_attr( $atts['show_category'], (bool) $settings['show_card_category'] ),
				'card_style'    => sanitize_key( $atts['layout'] ),
			)
		);
	}

	/**
	 * Interpret an optional boolean shortcode attribute.
	 *
	 * @param string $value    Raw attribute.
	 * @param bool   $fallback Value used when the attribute is omitted.
	 * @return bool
	 */
	private static function bool_attr( $value, $fallback ) {
		if ( '' === $value ) {
			return $fallback;
		}
		return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
