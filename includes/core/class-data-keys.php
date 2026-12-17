<?php
/**
 * Storage identifiers (post type, taxonomies, meta keys, image sizes).
 *
 * Every identifier that is written to the database is defined here, so the
 * rest of the plugin never hard-codes one.
 *
 * @package Catazilo
 * @since   4.0.0
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catazilo storage identifiers.
 */
final class Data_Keys {
	/**
	 * WordPress limits taxonomy names to 32 characters and post type names to 20.
	 */
	const TAXONOMY_MAX  = 32;
	const POST_TYPE_MAX = 20;

	const POST_TYPE = 'catazilo_product';

	const TAXONOMIES = array(
		'category' => 'catazilo_category',
		'brand'    => 'catazilo_brand',
		'tag'      => 'catazilo_tag',
	);

	const ATTRIBUTE_PREFIX = 'catazilo_attr_';

	const POST_META = array(
		'sku'                  => '_catazilo_sku',
		'gallery_ids'          => '_catazilo_gallery_ids',
		'attribute_visibility' => '_catazilo_attribute_visibility',
		'source_product'       => '_catazilo_source_product',
		'woo_details'          => '_catazilo_woo_details',
		'demo_example'         => '_catazilo_demo_example',
		'drafted_as_duplicate' => '_catazilo_drafted_as_duplicate',
	);

	const TERM_META = array(
		'image_id'   => 'catazilo_image_id',
		'order'      => 'catazilo_order',
		'smart_tags' => 'catazilo_smart_tags',
	);

	const IMAGE_SIZES = array(
		'card'    => 'catazilo_card',
		'gallery' => 'catazilo_gallery',
	);

	const REST_BASES = array(
		'post_type' => 'catazilo-products',
		'category'  => 'catazilo-categories',
		'brand'     => 'catazilo-brands',
		'tag'       => 'catazilo-tags',
		'attribute' => 'catazilo-attr-',
	);

	/**
	 * Product post type.
	 *
	 * @return string
	 */
	public static function post_type() {
		return self::POST_TYPE;
	}

	/**
	 * Core taxonomy: category, brand or tag.
	 *
	 * @param string $key category|brand|tag.
	 * @return string Empty string for an unknown key.
	 */
	public static function taxonomy( $key ) {
		return self::TAXONOMIES[ $key ] ?? '';
	}

	/**
	 * Core taxonomies keyed by category|brand|tag.
	 *
	 * @return array<string, string>
	 */
	public static function taxonomies() {
		return self::TAXONOMIES;
	}

	/**
	 * Attribute taxonomy prefix.
	 *
	 * @return string
	 */
	public static function attribute_prefix() {
		return self::ATTRIBUTE_PREFIX;
	}

	/**
	 * Taxonomy name of an attribute slug (at most 32 characters).
	 *
	 * Attribute slugs may be 20 characters long. "catazilo_attr_" leaves room
	 * for 18, so longer slugs keep their first characters plus a stable
	 * 5-character hash of the full slug.
	 *
	 * @param string $slug Attribute slug.
	 * @return string
	 */
	public static function attribute_taxonomy( $slug ) {
		$slug   = sanitize_title( (string) $slug );
		$prefix = self::ATTRIBUTE_PREFIX;
		$name   = $prefix . $slug;
		if ( strlen( $name ) <= self::TAXONOMY_MAX ) {
			return $name;
		}
		$room = self::TAXONOMY_MAX - strlen( $prefix ) - 6;
		return $prefix . substr( $slug, 0, max( 1, $room ) ) . '_' . substr( md5( $slug ), 0, 5 );
	}

	/**
	 * Post meta key.
	 *
	 * @param string $key Key from self::POST_META.
	 * @return string
	 */
	public static function post_meta( $key ) {
		return self::POST_META[ $key ] ?? '';
	}

	/**
	 * Term meta key.
	 *
	 * @param string $key Key from self::TERM_META.
	 * @return string
	 */
	public static function term_meta( $key ) {
		return self::TERM_META[ $key ] ?? '';
	}

	/**
	 * Registered image size name.
	 *
	 * @param string $key card|gallery.
	 * @return string
	 */
	public static function image_size( $key ) {
		return self::IMAGE_SIZES[ $key ] ?? 'large';
	}

	/**
	 * REST base for the post type, a core taxonomy, or the attribute prefix.
	 *
	 * @param string $key post_type|category|brand|tag|attribute.
	 * @return string
	 */
	public static function rest_base( $key ) {
		return self::REST_BASES[ $key ] ?? '';
	}

	/**
	 * Whether a taxonomy name belongs to Catazilo (core or attribute).
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	public static function owns_taxonomy( $taxonomy ) {
		$taxonomy = (string) $taxonomy;
		return in_array( $taxonomy, self::TAXONOMIES, true ) || 0 === strpos( $taxonomy, self::ATTRIBUTE_PREFIX );
	}
}
