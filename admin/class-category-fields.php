<?php
/**
 * Category image and display order.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Category media and ordering fields.
 */
class Category_Fields {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( catazilo_taxonomy( 'category' ) . '_add_form_fields', array( __CLASS__, 'add_fields' ) );
		add_action( catazilo_taxonomy( 'category' ) . '_edit_form_fields', array( __CLASS__, 'edit_fields' ) );
		add_action( 'created_' . catazilo_taxonomy( 'category' ), array( __CLASS__, 'save' ) );
		add_action( 'edited_' . catazilo_taxonomy( 'category' ), array( __CLASS__, 'save' ) );
		add_filter( 'manage_edit-' . catazilo_taxonomy( 'category' ) . '_columns', array( __CLASS__, 'columns' ) );
		add_filter( 'manage_' . catazilo_taxonomy( 'category' ) . '_custom_column', array( __CLASS__, 'column' ), 10, 3 );
	}

	/**
	 * Fields on the Add Category form.
	 *
	 * @return void
	 */
	public static function add_fields() {
		wp_nonce_field( 'catazilo_save_category_meta', 'catazilo_category_nonce' );
		?>
		<div class="form-field">
			<label for="catazilo-category-image-id"><?php esc_html_e( 'Collection Image', 'catazilo' ); ?></label>
			<div class="catazilo-term-image" id="catazilo-term-image"></div>
			<input type="hidden" id="catazilo-category-image-id" name="catazilo_image_id" value="" />
			<p>
				<button type="button" class="button catazilo-select-image"><?php esc_html_e( 'Select image', 'catazilo' ); ?></button>
				<button type="button" class="button-link catazilo-clear-image"><?php esc_html_e( 'Remove image', 'catazilo' ); ?></button>
			</p>
		</div>
		<div class="form-field">
			<label for="catazilo-category-order"><?php esc_html_e( 'Display Order', 'catazilo' ); ?></label>
			<input type="number" min="0" id="catazilo-category-order" name="catazilo_order" value="0" />
			<p><?php esc_html_e( 'Lower numbers appear first.', 'catazilo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Fields on the Edit Category form.
	 *
	 * @param \WP_Term $term Term.
	 * @return void
	 */
	public static function edit_fields( $term ) {
		$image_id = (int) get_term_meta( $term->term_id, catazilo_term_meta_key( 'image_id' ), true );
		$order    = (int) get_term_meta( $term->term_id, catazilo_term_meta_key( 'order' ), true );
		wp_nonce_field( 'catazilo_save_category_meta', 'catazilo_category_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="catazilo-category-image-id"><?php esc_html_e( 'Collection Image', 'catazilo' ); ?></label></th>
			<td>
				<div class="catazilo-term-image" id="catazilo-term-image">
					<?php
					if ( $image_id && wp_attachment_is_image( $image_id ) ) {
						echo wp_get_attachment_image( $image_id, 'thumbnail' );
					}
					?>
				</div>
				<input type="hidden" id="catazilo-category-image-id" name="catazilo_image_id" value="<?php echo esc_attr( (string) $image_id ); ?>" />
				<p>
					<button type="button" class="button catazilo-select-image"><?php esc_html_e( 'Select image', 'catazilo' ); ?></button>
					<button type="button" class="button-link catazilo-clear-image"><?php esc_html_e( 'Remove image', 'catazilo' ); ?></button>
				</p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="catazilo-category-order"><?php esc_html_e( 'Display Order', 'catazilo' ); ?></label></th>
			<td>
				<input type="number" min="0" id="catazilo-category-order" name="catazilo_order" value="<?php echo esc_attr( (string) $order ); ?>" />
				<p class="description"><?php esc_html_e( 'Lower numbers appear first.', 'catazilo' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Smart collection tags', 'catazilo' ); ?></th>
			<td>
				<?php
				$selected = array_map( 'absint', (array) get_term_meta( $term->term_id, catazilo_term_meta_key( 'smart_tags' ), true ) );
				$tags     = get_terms(
					array(
						'taxonomy'   => catazilo_taxonomy( 'tag' ),
						'hide_empty' => false,
					)
				);
				if ( is_wp_error( $tags ) || ! $tags ) {
					echo '<p>' . esc_html__( 'Create tags first, then choose them here. Products with those tags appear in this collection.', 'catazilo' ) . '</p>';
				} else {
					echo '<div class="catazilo-smart-tags">';
					foreach ( $tags as $tag ) {
						echo '<label><input type="checkbox" name="catazilo_smart_tags[]" value="' . esc_attr( (string) $tag->term_id ) . '" ' . checked( in_array( (int) $tag->term_id, $selected, true ), true, false ) . ' /> ' . esc_html( $tag->name ) . '</label> ';
					}
					echo '</div>';
					echo '<p class="description">' . esc_html__( 'Products with any selected tag are included, along with products assigned directly to this collection.', 'catazilo' ) . '</p>';
				}
				?>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Products in this collection', 'catazilo' ); ?></th>
			<td>
				<?php
				$view = get_term_link( $term );
				if ( ! is_wp_error( $view ) ) {
					echo '<p><a class="button" href="' . esc_url( $view ) . '">' . esc_html__( 'View collection', 'catazilo' ) . '</a></p>';
				}
				$products = new \WP_Query(
					array(
						'post_type'      => catazilo_post_type(),
						'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
						'posts_per_page' => 30,
						'tax_query'      => catazilo_collection_tax_query( $term ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Admin screen listing the products in this collection, limited to 30.
					)
				);
				if ( $products->have_posts() ) {
					echo '<ul>';
					foreach ( $products->posts as $product ) {
						$edit = get_edit_post_link( $product->ID );
						echo '<li>';
						if ( $edit ) {
							echo '<a href="' . esc_url( $edit ) . '">' . esc_html( get_the_title( $product ) ) . '</a>';
						} else {
							echo esc_html( get_the_title( $product ) );
						}
						echo '</li>';
					}
					echo '</ul>';
				} else {
					echo '<p>' . esc_html__( 'No products in this collection yet.', 'catazilo' ) . '</p>';
				}
				wp_reset_postdata();
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save category image and order. Missing nonce means quick edit, so existing values stay.
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public static function save( $term_id ) {
		if ( ! isset( $_POST['catazilo_category_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['catazilo_category_nonce'] ) ), 'catazilo_save_category_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		$image_id = absint( $_POST['catazilo_image_id'] ?? 0 );
		if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
			$image_id = 0;
		}
		update_term_meta( $term_id, catazilo_term_meta_key( 'image_id' ), $image_id );
		update_term_meta( $term_id, catazilo_term_meta_key( 'order' ), absint( $_POST['catazilo_order'] ?? 0 ) );
		$tags = isset( $_POST['catazilo_smart_tags'] ) && is_array( $_POST['catazilo_smart_tags'] ) ? array_map( 'absint', wp_unslash( $_POST['catazilo_smart_tags'] ) ) : array();
		update_term_meta( $term_id, catazilo_term_meta_key( 'smart_tags' ), array_values( array_filter( $tags ) ) );
	}

	/**
	 * Add an image column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'name' === $key ) {
				$new['catazilo_image'] = __( 'Image', 'catazilo' );
			}
			$new[ $key ] = $label;
		}
		return $new;
	}

	/**
	 * Render the image column.
	 *
	 * @param string $content  Column content.
	 * @param string $column   Column key.
	 * @param int    $term_id  Term ID.
	 * @return string
	 */
	public static function column( $content, $column, $term_id ) {
		if ( 'catazilo_image' !== $column ) {
			return $content;
		}
		$image_id = (int) get_term_meta( $term_id, catazilo_term_meta_key( 'image_id' ), true );
		if ( ! $image_id || ! wp_attachment_is_image( $image_id ) ) {
			return '—';
		}
		return wp_get_attachment_image( $image_id, array( 40, 40 ), false, array( 'style' => 'width:40px;height:40px;object-fit:cover;' ) );
	}
}
