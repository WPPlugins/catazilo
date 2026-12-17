<?php
/**
 * Shared frontend rendering helpers.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders catalog components used by templates, shortcodes, and blocks.
 */
class Product_Presenter {
	/**
	 * Render a responsive product grid.
	 *
	 * @param \WP_Query            $query Query.
	 * @param array<string, mixed> $args  Display arguments.
	 * @return string
	 */
	public static function grid( $query, $args = array() ) {
		$settings = catazilo_get_settings();
		$args     = wp_parse_args(
			$args,
			array(
				'columns'       => 0,
				'show_image'    => true,
				'show_excerpt'  => (bool) $settings['show_card_excerpt'],
				'show_category' => (bool) $settings['show_card_category'],
				'show_toolbar'  => false,
				'card_style'    => '',
			)
		);
		$card_style = catazilo_resolve_card_style( (string) $args['card_style'] );
		$args['show_image'] = ! isset( $args['show_image'] ) || $args['show_image'];

		ob_start();

		if ( ! empty( $args['show_toolbar'] ) ) {
			catazilo_get_template( 'partials/catalog-toolbar.php' );
		}

		if ( ! $query->have_posts() ) {
			echo '<p class="catazilo-empty" role="status">' . esc_html__( 'No products found.', 'catazilo' ) . '</p>';
			wp_reset_postdata();
			return (string) ob_get_clean();
		}

		$columns = absint( $args['columns'] );
		echo '<div class="catazilo-grid catazilo-product-grid catazilo-grid--' . esc_attr( $card_style ) . '" style="' . esc_attr( catazilo_grid_style( $columns ) ) . '">';
		$rendered = array();
		while ( $query->have_posts() ) {
			$query->the_post();
			// Render each product once even if a query filter returns a row twice.
			if ( isset( $rendered[ get_the_ID() ] ) ) {
				continue;
			}
			$rendered[ get_the_ID() ] = true;
			catazilo_get_template(
				'content-product.php',
				array(
					'product_id'    => get_the_ID(),
					'show_image'    => (bool) $args['show_image'],
					'show_excerpt'  => (bool) $args['show_excerpt'],
					'show_category' => (bool) $args['show_category'],
					'columns'       => $columns,
					'card_style'    => $card_style,
				)
			);
		}
		echo '</div>';
		wp_reset_postdata();

		return (string) ob_get_clean();
	}

	/**
	 * Render one product summary for the single-product shortcode and block.
	 *
	 * @param int                  $product_id Product ID.
	 * @param array<string, mixed> $args       Display arguments.
	 * @return string
	 */
	public static function single_embed( $product_id, $args = array() ) {
		$product = get_post( $product_id );
		if ( ! $product || catazilo_post_type() !== $product->post_type ) {
			return current_user_can( 'edit_posts' )
				? '<p class="catazilo-empty">' . esc_html__( 'Product not found.', 'catazilo' ) . '</p>'
				: '';
		}

		if ( ! catazilo_product_content_visible( $product ) ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'show_image'   => true,
				'show_excerpt' => true,
				'show_specs'   => true,
			)
		);

		ob_start();
		echo '<article class="catazilo-embed">';
		if ( ! empty( $args['show_image'] ) ) {
			echo '<a class="catazilo-embed-media" href="' . esc_url( get_permalink( $product ) ) . '">';
			if ( has_post_thumbnail( $product ) ) {
				echo get_the_post_thumbnail(
					$product,
					'large',
					array(
						'class' => 'catazilo-embed-image',
						'alt'   => trim( (string) get_post_meta( get_post_thumbnail_id( $product ), '_wp_attachment_image_alt', true ) ),
					)
				);
			} else {
				echo '<img src="' . esc_url( catazilo_placeholder_url() ) . '" alt="" width="800" height="800" />';
			}
			echo '</a>';
		}
		echo '<h2 class="catazilo-embed-title"><a href="' . esc_url( get_permalink( $product ) ) . '">' . esc_html( get_the_title( $product ) ) . '</a></h2>';
		if ( ! empty( $args['show_excerpt'] ) && $product->post_excerpt ) {
			echo '<div class="catazilo-embed-excerpt">' . wp_kses_post( wpautop( $product->post_excerpt ) ) . '</div>';
		}
		if ( ! empty( $args['show_specs'] ) ) {
			catazilo_get_template( 'product-specifications.php', array( 'product_id' => $product_id ) );
		}
		echo '</article>';
		return (string) ob_get_clean();
	}

	/**
	 * Render category cards.
	 *
	 * @param array<string, mixed> $args Display arguments.
	 * @return string
	 */
	public static function categories( $args = array() ) {
		$settings = catazilo_get_settings();
		$args     = wp_parse_args(
			$args,
			array(
				'parent'        => '',
				'show_children' => true,
				'show_image'    => true,
				'show_count'    => true,
				'columns'       => (int) $settings['category_columns'],
				'hide_empty'    => false,
			)
		);

		$parent_id = 0;
		if ( '' !== (string) $args['parent'] ) {
			if ( is_numeric( $args['parent'] ) ) {
				$parent_id = absint( $args['parent'] );
			} else {
				$term = get_term_by( 'slug', sanitize_title( (string) $args['parent'] ), catazilo_taxonomy( 'category' ) );
				$parent_id = $term instanceof \WP_Term ? (int) $term->term_id : -1;
			}
		}

		if ( -1 === $parent_id ) {
			return '<p class="catazilo-empty" role="status">' . esc_html__( 'No collections found.', 'catazilo' ) . '</p>';
		}

		$terms = get_terms(
			array(
				'taxonomy'   => catazilo_taxonomy( 'category' ),
				'parent'     => $parent_id,
				'hide_empty' => (bool) $args['hide_empty'],
				'pad_counts' => true,
			)
		);

		if ( is_wp_error( $terms ) || ! $terms ) {
			if ( $parent_id > 0 ) {
				return '';
			}
			return '<p class="catazilo-empty" role="status">' . esc_html__( 'No collections found.', 'catazilo' ) . '</p>';
		}

		usort(
			$terms,
			static function ( $a, $b ) {
				$order_a = (int) get_term_meta( $a->term_id, catazilo_term_meta_key( 'order' ), true );
				$order_b = (int) get_term_meta( $b->term_id, catazilo_term_meta_key( 'order' ), true );
				if ( $order_a === $order_b ) {
					return strcasecmp( $a->name, $b->name );
				}
				return $order_a <=> $order_b;
			}
		);

		$columns = max( 1, min( 6, absint( $args['columns'] ) ) );
		ob_start();
		echo '<div class="catazilo-grid catazilo-category-grid" style="' . esc_attr( catazilo_grid_style( $columns ) ) . '">';
		foreach ( $terms as $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			echo '<article class="catazilo-card catazilo-category-card"><div class="catazilo-card-inner">';
			if ( ! empty( $args['show_image'] ) ) {
				$image_id = (int) get_term_meta( $term->term_id, catazilo_term_meta_key( 'image_id' ), true );
				echo '<a class="catazilo-card-image-link" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true"><span class="catazilo-card-media is-' . esc_attr( catazilo_get_settings()['image_ratio'] ) . '">';
				if ( $image_id && wp_attachment_is_image( $image_id ) ) {
					echo wp_get_attachment_image(
						$image_id,
						catazilo_image_size( 'card' ),
						false,
						array(
							'class'   => 'catazilo-card-image',
							'loading' => 'lazy',
							'sizes'   => catazilo_image_sizes_attr( $columns ),
						)
					);
				} else {
					echo '<img class="catazilo-card-image is-placeholder" src="' . esc_url( catazilo_placeholder_url() ) . '" alt="" width="800" height="800" loading="lazy" />';
				}
				echo '</span></a>';
			}
			echo '<div class="catazilo-card-body"><h2 class="catazilo-card-title"><a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a></h2>';
			if ( ! empty( $args['show_count'] ) ) {
				echo '<p class="catazilo-count">' . esc_html(
					sprintf(
						/* translators: %d: number of products. */
						_n( '%d product', '%d products', (int) $term->count, 'catazilo' ),
						(int) $term->count
					)
				) . '</p>';
			}
			if ( ! empty( $args['show_children'] ) ) {
				$children = get_terms(
					array(
						'taxonomy'   => catazilo_taxonomy( 'category' ),
						'parent'     => $term->term_id,
						'hide_empty' => false,
					)
				);
				if ( ! is_wp_error( $children ) && $children ) {
					echo '<ul class="catazilo-child-list">';
					foreach ( $children as $child ) {
						$child_link = get_term_link( $child );
						if ( is_wp_error( $child_link ) ) {
							continue;
						}
						echo '<li><a href="' . esc_url( $child_link ) . '">' . esc_html( $child->name ) . '</a></li>';
					}
					echo '</ul>';
				}
			}
			echo '</div></div></article>';
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Visible specification rows for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function specification_rows( $product_id ) {
		$rows = array();
		foreach ( Attribute_Registry::all() as $attribute ) {
			if ( ! Attribute_Registry::is_visible_for_product( $product_id, $attribute ) ) {
				continue;
			}
			$taxonomy = Attribute_Registry::taxonomy( $attribute['slug'] );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $product_id, $taxonomy );
			if ( ! $terms || is_wp_error( $terms ) ) {
				continue;
			}
			$names = array();
			foreach ( $terms as $term ) {
				$name = trim( (string) $term->name );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
			$label = trim( (string) $attribute['name'] );
			$value = implode( ', ', $names );
			if ( '' === $label || '' === trim( $value ) ) {
				continue;
			}
			$rows[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		return $rows;
	}
}
