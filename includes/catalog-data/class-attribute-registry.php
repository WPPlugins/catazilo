<?php
/**
 * Global catalog attributes stored as private taxonomies.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reusable specification attributes. These are not purchasable variations.
 */
class Attribute_Registry {
	const OPTION = 'catazilo_attributes';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_taxonomies' ), 6 );
	}

	/**
	 * Taxonomy name for an attribute slug (at most 32 characters, see Data_Keys::attribute_taxonomy()).
	 *
	 * @param string $slug Attribute slug.
	 * @return string
	 */
	public static function taxonomy( $slug ) {
		return Data_Keys::attribute_taxonomy( $slug );
	}

	/**
	 * Whether another attribute already resolves to the taxonomy name of a slug.
	 *
	 * @param string                              $slug Attribute slug.
	 * @param array<string, array<string, mixed>> $all  Stored definitions.
	 * @return bool
	 */
	private static function taxonomy_taken( $slug, $all ) {
		$taxonomy = self::taxonomy( $slug );
		foreach ( array_keys( $all ) as $other ) {
			if ( (string) $other !== $slug && self::taxonomy( (string) $other ) === $taxonomy ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * All attribute definitions sorted by position.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$clean = array();
		foreach ( $stored as $slug => $attribute ) {
			if ( ! is_array( $attribute ) ) {
				continue;
			}
			$key = sanitize_title( (string) $slug );
			if ( '' === $key || strlen( $key ) > 20 ) {
				continue;
			}
			$clean[ $key ] = array(
				'name'         => sanitize_text_field( (string) ( $attribute['name'] ?? $key ) ),
				'slug'         => $key,
				'filter_label' => sanitize_text_field( (string) ( $attribute['filter_label'] ?? '' ) ),
				'visible'      => empty( $attribute['visible'] ) ? 0 : 1,
				'filterable'   => empty( $attribute['filterable'] ) ? 0 : 1,
				'position'     => absint( $attribute['position'] ?? 0 ),
			);
		}

		uasort(
			$clean,
			static function ( $a, $b ) {
				if ( $a['position'] === $b['position'] ) {
					// Same display order: natural A–Z / numeric order.
					return class_exists( __NAMESPACE__ . '\\Filter_Sidebar' ) ? Filter_Sidebar::compare_labels( (string) $a['name'], (string) $b['name'] ) : strnatcasecmp( $a['name'], $b['name'] );
				}
				return $a['position'] <=> $b['position'];
			}
		);

		/**
		 * Filters global attribute definitions.
		 *
		 * @param array<string, array<string, mixed>> $clean Attribute definitions keyed by slug.
		 */
		return apply_filters( 'catazilo_attribute_definitions', $clean );
	}

	/**
	 * One attribute definition.
	 *
	 * @param string $slug Attribute slug.
	 * @return array<string, mixed>|null
	 */
	public static function get( $slug ) {
		$all = self::all();
		$slug = sanitize_title( $slug );
		return $all[ $slug ] ?? null;
	}

	/**
	 * Register a private taxonomy for each attribute.
	 *
	 * @return void
	 */
	public static function register_taxonomies() {
		foreach ( self::all() as $attribute ) {
			$taxonomy = self::taxonomy( $attribute['slug'] );
			if ( strlen( $taxonomy ) > 32 || taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			register_taxonomy(
				$taxonomy,
				array( catazilo_post_type() ),
				array(
					'labels'             => array(
						'name'          => $attribute['name'],
						'singular_name' => $attribute['name'],
					),
					'public'             => false,
					'publicly_queryable' => false,
					'hierarchical'       => false,
					'show_ui'            => false,
					'show_in_menu'       => false,
					'show_in_nav_menus'  => false,
					'show_admin_column'  => false,
					'show_in_rest'       => true,
					'rest_base'          => Data_Keys::rest_base( 'attribute' ) . $attribute['slug'],
					'rewrite'            => false,
					'query_var'          => false,
					'capabilities'       => array(
						'manage_terms' => 'manage_categories',
						'edit_terms'   => 'manage_categories',
						'delete_terms' => 'manage_categories',
						'assign_terms' => 'edit_posts',
					),
				)
			);
		}
	}

	/**
	 * Create or update an attribute.
	 *
	 * @param array<string, mixed> $data     Attribute fields.
	 * @param string               $original Original slug when editing.
	 * @return true|\WP_Error
	 */
	public static function save( $data, $original = '' ) {
		if ( ! current_user_can( 'manage_categories' ) ) {
			return new \WP_Error( 'catazilo_forbidden', __( 'You are not allowed to manage attributes.', 'catazilo' ) );
		}

		$name = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$slug = sanitize_title( (string) ( $data['slug'] ?? $name ) );
		$slug = substr( $slug, 0, 20 );

		if ( '' === $name || '' === $slug ) {
			return new \WP_Error( 'catazilo_attribute_name', __( 'Enter an attribute name.', 'catazilo' ) );
		}

		if ( strlen( self::taxonomy( $slug ) ) > 32 ) {
			return new \WP_Error( 'catazilo_attribute_slug', __( 'That attribute slug is too long.', 'catazilo' ) );
		}

		$all      = self::raw();
		$original = sanitize_title( $original );

		if ( '' !== $original && $original !== $slug ) {
			return new \WP_Error( 'catazilo_attribute_slug_locked', __( 'Attribute slugs cannot be changed after they are created.', 'catazilo' ) );
		}

		if ( '' === $original && ( isset( $all[ $slug ] ) || self::taxonomy_taken( $slug, $all ) ) ) {
			return new \WP_Error( 'catazilo_attribute_exists', __( 'An attribute with that slug already exists.', 'catazilo' ) );
		}

		$position = array_key_exists( 'position', $data ) ? absint( $data['position'] ) : count( $all );

		$all[ $slug ] = array(
			'name'         => $name,
			'slug'         => $slug,
			'filter_label' => sanitize_text_field( (string) ( $data['filter_label'] ?? '' ) ),
			'visible'      => empty( $data['visible'] ) ? 0 : 1,
			'filterable'   => empty( $data['filterable'] ) ? 0 : 1,
			'position'     => $position,
		);

		update_option( self::OPTION, $all, false );
		self::register_taxonomies();

		return true;
	}

	/**
	 * Delete an attribute and its terms. Media files are not involved.
	 *
	 * @param string $slug Attribute slug.
	 * @return true|\WP_Error
	 */
	public static function delete( $slug ) {
		if ( ! current_user_can( 'manage_categories' ) ) {
			return new \WP_Error( 'catazilo_forbidden', __( 'You are not allowed to delete attributes.', 'catazilo' ) );
		}

		$slug = sanitize_title( $slug );
		$all  = self::raw();
		if ( ! isset( $all[ $slug ] ) ) {
			return new \WP_Error( 'catazilo_missing', __( 'That attribute does not exist.', 'catazilo' ) );
		}

		$taxonomy = self::taxonomy( $slug );
		if ( taxonomy_exists( $taxonomy ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					wp_delete_term( $term->term_id, $taxonomy );
				}
			}
		}

		unset( $all[ $slug ] );
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Create an attribute when the slug is new, then register its taxonomy.
	 *
	 * @param string $name Display name.
	 * @param string $slug Attribute slug.
	 * @return string Sanitized slug, or an empty string when the name is unusable.
	 */
	public static function ensure( $name, $slug ) {
		$name = sanitize_text_field( $name );
		$slug = substr( sanitize_title( $slug ), 0, 20 );
		if ( '' === $name || '' === $slug || strlen( self::taxonomy( $slug ) ) > 32 ) {
			return '';
		}

		$all = self::raw();
		if ( ! isset( $all[ $slug ] ) && self::taxonomy_taken( $slug, $all ) ) {
			return '';
		}
		if ( ! isset( $all[ $slug ] ) ) {
			$all[ $slug ] = array(
				'name'         => $name,
				'slug'         => $slug,
				'filter_label' => '',
				'visible'      => 1,
				'filterable'   => 1,
				'position'     => count( $all ),
			);
			update_option( self::OPTION, $all, false );
		}

		self::register_taxonomies();
		return $slug;
	}

	/**
	 * Ensure a term exists and return its ID.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $name     Term name.
	 * @return int
	 */
	public static function ensure_term( $taxonomy, $name ) {
		$name = sanitize_text_field( $name );
		if ( '' === $name || ! taxonomy_exists( $taxonomy ) ) {
			return 0;
		}

		$existing = term_exists( $name, $taxonomy );
		if ( $existing ) {
			return (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
		}

		$created = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $created ) ) {
			catazilo_log( $created->get_error_message() );
			return 0;
		}

		return (int) $created['term_id'];
	}

	/**
	 * Whether an attribute is visible on one product page.
	 *
	 * @param int                  $product_id Product ID.
	 * @param array<string, mixed> $attribute  Attribute definition.
	 * @return bool
	 */
	public static function is_visible_for_product( $product_id, $attribute ) {
		$map = get_post_meta( $product_id, catazilo_meta_key( 'attribute_visibility' ), true );
		$slug = $attribute['slug'];
		if ( is_array( $map ) && array_key_exists( $slug, $map ) ) {
			return (bool) $map[ $slug ];
		}
		return ! empty( $attribute['visible'] );
	}

	/**
	 * Raw stored definitions without sorting filters.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function raw() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}
}
