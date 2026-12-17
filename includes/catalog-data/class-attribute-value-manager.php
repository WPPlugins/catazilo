<?php
/**
 * Attribute values (terms) managed without page reloads.
 *
 * Used by Catazilo → Attributes (add, rename, delete, bulk delete) and by
 * the Product Specifications box in the product editor (add values and tick
 * them for the product). Values are ordinary terms of the attribute's
 * registered taxonomy; nothing else is stored.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX endpoints for attribute values.
 */
class Attribute_Value_Manager {
	const NONCE = 'catazilo_attribute_values';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_catazilo_attr_values_add', array( __CLASS__, 'ajax_add' ) );
		add_action( 'wp_ajax_catazilo_attr_values_rename', array( __CLASS__, 'ajax_rename' ) );
		add_action( 'wp_ajax_catazilo_attr_values_delete', array( __CLASS__, 'ajax_delete' ) );
	}

	/**
	 * Shared checks: nonce, capability and a registered attribute taxonomy.
	 *
	 * @return array{slug: string, taxonomy: string}
	 */
	private static function guard() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'catazilo' ) ), 403 );
		}
		$slug     = isset( $_POST['attribute'] ) ? sanitize_title( wp_unslash( $_POST['attribute'] ) ) : '';
		$taxonomy = Attribute_Registry::taxonomy( $slug );
		if ( '' === $slug || ! Attribute_Registry::get( $slug ) || ! taxonomy_exists( $taxonomy ) ) {
			wp_send_json_error( array( 'message' => __( 'This attribute no longer exists.', 'catazilo' ) ), 400 );
		}
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || ! current_user_can( $tax->cap->edit_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change attribute values.', 'catazilo' ) ), 403 );
		}
		return array(
			'slug'     => $slug,
			'taxonomy' => $taxonomy,
		);
	}

	/**
	 * Term data for the browser.
	 *
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>
	 */
	public static function term_data( $term ) {
		return array(
			'id'    => (int) $term->term_id,
			'name'  => html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'slug'  => urldecode( (string) $term->slug ),
			'count' => (int) $term->count,
		);
	}

	/**
	 * Existing value with the same name (case- and accent-insensitive).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @param int    $exclude  Term ID to ignore.
	 * @return \WP_Term|null
	 */
	private static function find_by_name( $taxonomy, $name, $exclude = 0 ) {
		$key   = strtolower( remove_accents( trim( $name ) ) );
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return null;
		}
		foreach ( $terms as $term ) {
			if ( (int) $term->term_id !== (int) $exclude && strtolower( remove_accents( html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) === $key ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Add one or more values (one per line). Existing names are reused.
	 *
	 * @return void
	 */
	public static function ajax_add() {
		$ctx   = self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::guard().
		$raw   = isset( $_POST['values'] ) ? sanitize_textarea_field( wp_unslash( $_POST['values'] ) ) : '';
		// phpcs:enable
		$lines = array_values( array_unique( array_filter( array_map( 'trim', (array) preg_split( '/\r\n|\r|\n/', $raw ) ) ) ) );
		if ( ! $lines ) {
			wp_send_json_error( array( 'message' => __( 'Enter at least one value.', 'catazilo' ) ), 400 );
		}
		$added   = array();
		$existed = array();
		$failed  = array();
		foreach ( array_slice( $lines, 0, 200 ) as $name ) {
			$name = sanitize_text_field( $name );
			if ( '' === $name || '' === sanitize_title( $name ) ) {
				$failed[] = $name;
				continue;
			}
			$found = self::find_by_name( $ctx['taxonomy'], $name );
			if ( $found ) {
				$existed[] = self::term_data( $found );
				continue;
			}
			$created = wp_insert_term( $name, $ctx['taxonomy'] );
			if ( is_wp_error( $created ) ) {
				$failed[] = $name;
				continue;
			}
			$term = get_term( (int) $created['term_id'], $ctx['taxonomy'] );
			if ( $term instanceof \WP_Term ) {
				$added[] = self::term_data( $term );
			}
		}
		$parts = array();
		if ( $added ) {
			/* translators: %d: number of values. */
			$parts[] = sprintf( _n( '%d value added.', '%d values added.', count( $added ), 'catazilo' ), count( $added ) );
		}
		if ( $existed ) {
			/* translators: %d: number of values. */
			$parts[] = sprintf( _n( '%d already existed.', '%d already existed.', count( $existed ), 'catazilo' ), count( $existed ) );
		}
		if ( $failed ) {
			/* translators: %s: list of values. */
			$parts[] = sprintf( __( 'Not added: %s', 'catazilo' ), implode( ', ', $failed ) );
		}
		wp_send_json_success(
			array(
				'added'   => $added,
				'existed' => $existed,
				'failed'  => $failed,
				'message' => implode( ' ', $parts ),
			)
		);
	}

	/**
	 * Rename values: renames[term_id] = new name. The slug is kept, so
	 * product assignments, filters, links and shortcodes keep working.
	 *
	 * @return void
	 */
	public static function ajax_rename() {
		$ctx     = self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::guard().
		$renames = isset( $_POST['renames'] ) && is_array( $_POST['renames'] ) ? wp_unslash( $_POST['renames'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per item.
		// phpcs:enable
		$updated = array();
		$errors  = array();
		foreach ( $renames as $term_id => $name ) {
			$term_id = absint( $term_id );
			$name    = sanitize_text_field( (string) $name );
			$term    = $term_id ? get_term( $term_id, $ctx['taxonomy'] ) : null;
			if ( ! $term instanceof \WP_Term ) {
				$errors[] = __( 'A value no longer exists.', 'catazilo' );
				continue;
			}
			if ( '' === $name ) {
				/* translators: %s: value name. */
				$errors[] = sprintf( __( '"%s": the name cannot be empty. Use Delete to remove a value.', 'catazilo' ), $term->name );
				continue;
			}
			if ( self::find_by_name( $ctx['taxonomy'], $name, $term_id ) ) {
				/* translators: %s: value name. */
				$errors[] = sprintf( __( '"%s" already exists.', 'catazilo' ), $name );
				continue;
			}
			$result = wp_update_term( $term_id, $ctx['taxonomy'], array( 'name' => $name ) );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
				continue;
			}
			$fresh = get_term( $term_id, $ctx['taxonomy'] );
			if ( $fresh instanceof \WP_Term ) {
				$updated[] = self::term_data( $fresh );
			}
		}
		if ( ! $updated && $errors ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ), 400 );
		}
		wp_send_json_success(
			array(
				'updated' => $updated,
				'message' => trim(
					/* translators: %d: number of values. */
					sprintf( _n( '%d value renamed.', '%d values renamed.', count( $updated ), 'catazilo' ), count( $updated ) ) . ' ' . implode( ' ', $errors )
				),
			)
		);
	}

	/**
	 * Delete values. Products are kept; they simply lose these values.
	 *
	 * @return void
	 */
	public static function ajax_delete() {
		$ctx     = self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::guard().
		$ids     = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint.
		// phpcs:enable
		$deleted = array();
		foreach ( array_unique( $ids ) as $term_id ) {
			$term = get_term( $term_id, $ctx['taxonomy'] );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$result = wp_delete_term( $term_id, $ctx['taxonomy'] );
			if ( true === $result ) {
				$deleted[] = (int) $term_id;
			}
		}
		if ( ! $deleted ) {
			wp_send_json_error( array( 'message' => __( 'Nothing was deleted.', 'catazilo' ) ), 400 );
		}
		wp_send_json_success(
			array(
				'deleted' => $deleted,
				/* translators: %d: number of values. */
				'message' => sprintf( _n( '%d value deleted.', '%d values deleted.', count( $deleted ), 'catazilo' ), count( $deleted ) ),
			)
		);
	}
}
