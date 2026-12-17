<?php
/**
 * Elementor dynamic tags for Catazilo products.
 *
 * Loaded only from the elementor/dynamic_tags/register hook, after Elementor
 * has defined its base classes. Values come from Product_Fields, so they match
 * the shortcode and Block Bindings exactly. No WooCommerce widgets are needed.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Modules\DynamicTags\Module as Tags;

/**
 * Text field: title, SKU, brands, categories, an attribute, descriptions...
 */
class Elementor_Product_Field_Tag extends \Elementor\Core\DynamicTags\Tag {
	/**
	 * Tag name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'catazilo-field';
	}

	/**
	 * Tag title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Product field', 'catazilo' );
	}

	/**
	 * Tag group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'catazilo';
	}

	/**
	 * Tag categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( Tags::TEXT_CATEGORY, Tags::URL_CATEGORY, Tags::POST_META_CATEGORY );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$attributes = array();
		foreach ( Attribute_Registry::all() as $slug => $attribute ) {
			$attributes[ $slug ] = (string) $attribute['name'];
		}
		$this->add_control(
			'field',
			array(
				'label'   => __( 'Field', 'catazilo' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'sku',
				'options' => Product_Fields::fields( true ),
			)
		);
		$this->add_control(
			'attribute',
			array(
				'label'     => __( 'Attribute', 'catazilo' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => $attributes,
				'default'   => (string) ( array_key_first( $attributes ) ?? '' ),
				'condition' => array( 'field' => 'attribute' ),
			)
		);
		$this->add_control(
			'separator',
			array(
				'label'   => __( 'Separator', 'catazilo' ),
				'type'    => Controls_Manager::TEXT,
				'default' => ', ',
			)
		);
	}

	/**
	 * Output.
	 *
	 * @return void
	 */
	public function render() {
		$field = (string) $this->get_settings( 'field' );
		$html  = Product_Fields::html(
			$field,
			0,
			array(
				'attribute' => (string) $this->get_settings( 'attribute' ),
				'separator' => (string) $this->get_settings( 'separator' ),
			)
		);
		echo wp_kses_post( $html );
	}
}

/**
 * Featured image (first product image).
 */
class Elementor_Product_Image_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
	/**
	 * Tag name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'catazilo-image';
	}

	/**
	 * Tag title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Product image', 'catazilo' );
	}

	/**
	 * Tag group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'catazilo';
	}

	/**
	 * Tag categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( Tags::IMAGE_CATEGORY );
	}

	/**
	 * Value.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return array<string, mixed>
	 */
	public function get_value( array $options = array() ) {
		unset( $options );
		$id  = Product_Fields::product_id();
		$ids = $id ? catazilo_get_slide_ids( $id ) : array();
		if ( ! $ids ) {
			return array();
		}
		return array(
			'id'  => (int) $ids[0],
			'url' => (string) wp_get_attachment_image_url( (int) $ids[0], 'full' ),
		);
	}
}

/**
 * Gallery: featured image and gallery images, in order.
 */
class Elementor_Product_Gallery_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
	/**
	 * Tag name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'catazilo-gallery';
	}

	/**
	 * Tag title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Product gallery', 'catazilo' );
	}

	/**
	 * Tag group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'catazilo';
	}

	/**
	 * Tag categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( Tags::GALLERY_CATEGORY );
	}

	/**
	 * Value.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_value( array $options = array() ) {
		unset( $options );
		$id  = Product_Fields::product_id();
		$out = array();
		foreach ( $id ? catazilo_get_slide_ids( $id ) : array() as $attachment_id ) {
			$out[] = array(
				'id'  => (int) $attachment_id,
				'url' => (string) wp_get_attachment_image_url( (int) $attachment_id, 'full' ),
			);
		}
		return $out;
	}
}
