<?php
/**
 * Product list columns and filters.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extra columns for the products list.
 */
class Product_List_Table {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'manage_' . catazilo_post_type() . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . catazilo_post_type() . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	/**
	 * Add image and gallery columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$new['catazilo_thumb'] = __( 'Image', 'catazilo' );
			}
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['catazilo_sku'] = __( 'SKU', 'catazilo' );
			}
			if ( 'taxonomy-' . catazilo_taxonomy( 'tag' ) === $key ) {
				$new['catazilo_gallery'] = __( 'Gallery', 'catazilo' );
			}
		}
		if ( ! isset( $new['catazilo_thumb'] ) ) {
			$new['catazilo_thumb'] = __( 'Image', 'catazilo' );
		}
		if ( ! isset( $new['catazilo_gallery'] ) ) {
			$new['catazilo_gallery'] = __( 'Gallery', 'catazilo' );
		}
		return $new;
	}

	/**
	 * Render a custom column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Product ID.
	 * @return void
	 */
	public static function column( $column, $post_id ) {
		if ( 'catazilo_thumb' === $column ) {
			if ( has_post_thumbnail( $post_id ) ) {
				echo get_the_post_thumbnail( $post_id, array( 50, 50 ), array( 'style' => 'width:50px;height:50px;object-fit:cover;' ) );
			} else {
				echo '<span class="catazilo-no-image" aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No featured image', 'catazilo' ) . '</span>';
			}
			return;
		}

		if ( 'catazilo_gallery' === $column ) {
			echo esc_html( (string) count( catazilo_get_gallery_ids( $post_id ) ) );
			return;
		}

		if ( 'catazilo_sku' === $column ) {
			$sku = (string) get_post_meta( $post_id, catazilo_meta_key( 'sku' ), true );
			echo '' !== $sku ? esc_html( $sku ) : '—';
		}
	}
}
