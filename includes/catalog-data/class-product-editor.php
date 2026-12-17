<?php
/**
 * Product editor fields: gallery, specifications, and editor labels.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product metadata and editor meta boxes.
 */
class Product_Editor {
	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 11 );
		add_filter( 'use_block_editor_for_post', array( __CLASS__, 'use_classic_editor' ), 9999, 2 );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_classic_editor_for_type' ), 9999, 2 );
		add_filter( 'hidden_meta_boxes', array( __CLASS__, 'show_description_boxes' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . catazilo_post_type(), array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'preserve_description_characters' ), 20, 2 );
		add_filter( 'tiny_mce_before_init', array( __CLASS__, 'tinymce_keep_characters' ) );
		add_filter( 'the_editor_content', array( __CLASS__, 'editor_keep_characters' ) );
		add_filter( 'admin_post_thumbnail_html', array( __CLASS__, 'featured_image_note' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'title_notice' ) );
	}

	/**
	 * Register gallery meta for REST, revisions, and sanitization.
	 *
	 * @return void
	 */
	public static function register_meta() {
		if ( ! post_type_supports( catazilo_post_type(), 'revisions' ) ) {
			return;
		}

		register_post_meta(
			catazilo_post_type(),
			catazilo_meta_key( 'gallery_ids' ),
			array(
				'type'              => 'array',
				'single'            => true,
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'integer',
						),
					),
				),
				'revisions_enabled' => true,
				'sanitize_callback' => 'catazilo_sanitize_gallery_ids',
				'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
					unset( $allowed, $meta_key );
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);

		register_post_meta(
			catazilo_post_type(),
			catazilo_meta_key( 'attribute_visibility' ),
			array(
				'type'              => 'object',
				'single'            => true,
				'show_in_rest'      => false,
				'revisions_enabled' => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_visibility' ),
				'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
					unset( $allowed, $meta_key );
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);
	}

	/**
	 * Sanitize the per-product visibility map.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, int>
	 */
	public static function sanitize_visibility( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();
		foreach ( Attribute_Registry::all() as $slug => $attribute ) {
			unset( $attribute );
			if ( array_key_exists( $slug, $value ) ) {
				$clean[ $slug ] = empty( $value[ $slug ] ) ? 0 : 1;
			}
		}
		return $clean;
	}

	/**
	 * Products use the classic editor so both descriptions stay visible.
	 *
	 * @param bool     $use  Whether the block editor is enabled.
	 * @param \WP_Post $post Post being edited.
	 * @return bool
	 */
	public static function use_classic_editor( $use, $post ) {
		if ( $post instanceof \WP_Post && catazilo_post_type() === $post->post_type ) {
			return false;
		}
		return $use;
	}

	/**
	 * Keep the product post type on the classic editor.
	 *
	 * @param bool   $use       Whether the block editor is enabled.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function use_classic_editor_for_type( $use, $post_type ) {
		if ( catazilo_post_type() === $post_type ) {
			return false;
		}
		return $use;
	}

	/**
	 * Keep the description and gallery boxes open.
	 *
	 * @param string[]   $hidden Hidden meta box IDs.
	 * @param \WP_Screen $screen Current screen.
	 * @return string[]
	 */
	public static function show_description_boxes( $hidden, $screen ) {
		if ( ! $screen instanceof \WP_Screen || catazilo_post_type() !== $screen->id ) {
			return $hidden;
		}

		return array_values(
			array_diff(
				$hidden,
				array( 'catazilo_long_description', 'postexcerpt', 'catazilo_gallery', 'catazilo_attributes', 'postimagediv' )
			)
		);
	}

	/**
	 * Slot for the main description editor, shown in the same box style as the short description.
	 *
	 * @param \WP_Post $post Product.
	 * @return void
	 */
	public static function render_long_description( $post ) {
		unset( $post );
		echo '<p class="description">' . esc_html__( 'This is the long description. It appears on the single product page.', 'catazilo' ) . '</p>';
		echo '<div id="catazilo-long-editor-slot"></div>';
	}

	/**
	 * Short description field. Saved in the native excerpt.
	 *
	 * @param \WP_Post $post Product.
	 * @return void
	 */
	public static function render_short_description( $post ) {
		wp_editor(
			catazilo_decode_rich_text( $post->post_excerpt ),
			'catazilo_excerpt',
			array(
				'textarea_name' => 'excerpt',
				'textarea_rows' => 8,
				'media_buttons' => true,
				'teeny'         => false,
				'quicktags'     => true,
				'tinymce'       => array(
					'entity_encoding' => 'raw',
					'wpautop'         => true,
				),
			)
		);
		echo '<p class="description">' . esc_html__( 'A short summary for catalog cards and the top of the product page.', 'catazilo' ) . '</p>';
	}

	/**
	 * Add product meta boxes and relabel native fields.
	 *
	 * @return void
	 */
	public static function meta_boxes() {
		add_meta_box(
			'catazilo_long_description',
			__( 'Full Product Description', 'catazilo' ),
			array( __CLASS__, 'render_long_description' ),
			catazilo_post_type(),
			'normal',
			'high'
		);

		remove_meta_box( 'postexcerpt', catazilo_post_type(), 'normal' );
		add_meta_box(
			'postexcerpt',
			__( 'Product Short Description', 'catazilo' ),
			array( __CLASS__, 'render_short_description' ),
			catazilo_post_type(),
			'normal',
			'high'
		);

		add_meta_box(
			'catazilo_sku',
			__( 'SKU', 'catazilo' ),
			array( __CLASS__, 'render_sku_box' ),
			catazilo_post_type(),
			'side',
			'high'
		);

		add_meta_box(
			'catazilo_gallery',
			__( 'Product Gallery', 'catazilo' ),
			array( __CLASS__, 'render_gallery_box' ),
			catazilo_post_type(),
			'normal',
			'default'
		);

		add_meta_box(
			'catazilo_attributes',
			__( 'Product Specifications', 'catazilo' ),
			array( __CLASS__, 'render_attributes_box' ),
			catazilo_post_type(),
			'normal',
			'default'
		);

		remove_meta_box( 'postimagediv', catazilo_post_type(), 'side' );
		add_meta_box(
			'postimagediv',
			__( 'Product Featured Image', 'catazilo' ),
			'post_thumbnail_meta_box',
			catazilo_post_type(),
			'side',
			'high'
		);

		remove_meta_box( 'pageparentdiv', catazilo_post_type(), 'side' );
		add_meta_box(
			'pageparentdiv',
			__( 'Product Order', 'catazilo' ),
			'page_attributes_meta_box',
			catazilo_post_type(),
			'side',
			'low'
		);
	}

	/**
	 * SKU field used by catalog search and the SKU filter.
	 *
	 * @param \WP_Post $post Product.
	 * @return void
	 */
	public static function render_sku_box( $post ) {
		wp_nonce_field( 'catazilo_save_product_meta', 'catazilo_product_meta_nonce' );
		$sku = (string) get_post_meta( $post->ID, catazilo_meta_key( 'sku' ), true );
		?>
		<label class="screen-reader-text" for="catazilo-sku"><?php esc_html_e( 'SKU', 'catazilo' ); ?></label>
		<input id="catazilo-sku" name="catazilo_sku" type="text" class="widefat" value="<?php echo esc_attr( $sku ); ?>" />
		<p class="description"><?php esc_html_e( 'Visitors can search for this code and filter the catalog by it.', 'catazilo' ); ?></p>
		<?php
	}

	/**
	 * Gallery meta box.
	 *
	 * @param \WP_Post $post Product.
	 * @return void
	 */
	public static function render_gallery_box( $post ) {
		$ids = catazilo_get_gallery_ids( $post->ID );
		wp_nonce_field( 'catazilo_save_product_meta', 'catazilo_product_meta_nonce' );
		// Stored IDs are kept as they are, even when an attachment can no longer
		// be displayed (for example a file deleted outside WordPress), so saving
		// the product never drops gallery data silently.
		$items = array();
		foreach ( $ids as $id ) {
			$thumb   = wp_get_attachment_image(
				$id,
				'medium',
				false,
				array(
					'draggable' => 'false',
					'alt'       => '',
					'loading'   => 'lazy',
				)
			);
			$items[] = array(
				'id'    => (int) $id,
				'thumb' => (string) $thumb,
				'name'  => $thumb ? (string) get_the_title( $id ) : '',
			);
		}
		$count = count( $items );
		$grip  = wp_kses( '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>', catazilo_kses_allowed_svg() );
		$cross = wp_kses( '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>', catazilo_kses_allowed_svg() );
		?>
		<div class="catazilo-gallery-manager<?php echo $count ? '' : ' is-empty'; ?>" data-catazilo-gallery-manager>
			<p class="description catazilo-gallery-intro">
				<?php esc_html_e( 'Gallery images are separate from the featured image. Drag images to reorder them, or focus an image and use Shift + arrow keys. Removing an image only removes it from this product; the file stays in the Media Library.', 'catazilo' ); ?>
			</p>
			<ul class="catazilo-gallery-admin" id="catazilo-gallery-list" aria-label="<?php esc_attr_e( 'Gallery images, in display order', 'catazilo' ); ?>">
				<?php foreach ( $items as $index => $item ) : ?>
					<?php
					$label = '' !== $item['name']
						/* translators: 1: position, 2: image count, 3: image title. */
						? sprintf( __( 'Image %1$d of %2$d: %3$s', 'catazilo' ), $index + 1, $count, $item['name'] )
						/* translators: 1: position, 2: image count, 3: attachment ID. */
						: sprintf( __( 'Image %1$d of %2$d: missing file (ID %3$d)', 'catazilo' ), $index + 1, $count, $item['id'] );
					?>
					<li class="catazilo-gallery-admin-item<?php echo '' === $item['thumb'] ? ' is-missing' : ''; ?>" data-id="<?php echo esc_attr( (string) $item['id'] ); ?>" data-name="<?php echo esc_attr( $item['name'] ); ?>" tabindex="<?php echo 0 === $index ? '0' : '-1'; ?>" aria-label="<?php echo esc_attr( $label ); ?>">
						<span class="catazilo-gallery-frame">
							<?php
							if ( '' !== $item['thumb'] ) {
								echo $item['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core image markup.
							} else {
								echo '<span class="catazilo-gallery-missing">' . esc_html__( 'Missing file', 'catazilo' ) . '</span>';
							}
							?>
						</span>
						<span class="catazilo-gallery-handle" aria-hidden="true"><?php echo $grip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg(). ?></span>
						<span class="catazilo-gallery-position" aria-hidden="true"><?php echo esc_html( (string) ( $index + 1 ) ); ?></span>
						<button type="button" class="catazilo-remove-gallery" tabindex="-1" aria-label="<?php esc_attr_e( 'Remove from this gallery (the file stays in the Media Library)', 'catazilo' ); ?>" title="<?php esc_attr_e( 'Remove from gallery', 'catazilo' ); ?>"><?php echo $cross; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_svg(). ?></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="catazilo-gallery-empty">
				<span class="catazilo-gallery-empty-icon" aria-hidden="true"><?php echo wp_kses( '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/></svg>', catazilo_kses_allowed_svg() ); ?></span>
				<p><strong><?php esc_html_e( 'No gallery images yet', 'catazilo' ); ?></strong><br /><?php esc_html_e( 'Add photos from the Media Library. They appear after the featured image on the product page.', 'catazilo' ); ?></p>
			</div>
			<div class="catazilo-gallery-toolbar">
				<button type="button" class="button button-secondary catazilo-add-gallery-btn" id="catazilo-add-gallery">
					<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
					<?php esc_html_e( 'Add Gallery Images', 'catazilo' ); ?>
				</button>
				<span class="catazilo-gallery-count" data-catazilo-gallery-count></span>
			</div>
			<p class="screen-reader-text" data-catazilo-gallery-status aria-live="polite"></p>
			<input type="hidden" id="catazilo-gallery-ids" name="catazilo_gallery_ids" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>" />
		</div>
		<?php
	}

	/**
	 * Specifications meta box.
	 *
	 * @param \WP_Post $post Product.
	 * @return void
	 */
	public static function render_attributes_box( $post ) {
		$attributes = Attribute_Registry::all();
		wp_nonce_field( 'catazilo_save_product_meta', 'catazilo_product_meta_nonce' );

		if ( ! $attributes ) {
			$url = admin_url( 'admin.php?page=catazilo-attributes' );
			echo '<p>' . esc_html__( 'No specifications have been created yet.', 'catazilo' ) . '</p>';
			if ( current_user_can( 'manage_categories' ) ) {
				echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Add attributes', 'catazilo' ) . '</a></p>';
			}
			return;
		}

		?>
		<div class="catazilo-specs-editor" data-catazilo-specs>
			<div class="catazilo-specs-editor-bar">
				<p class="description"><?php esc_html_e( 'Choose reusable values or add new ones. Attributes describe the product. They are not prices, stock, or purchase options.', 'catazilo' ); ?></p>
				<div class="catazilo-specs-editor-tools">
					<button type="button" class="button-link" data-catazilo-specs-all="open"><?php esc_html_e( 'Expand all', 'catazilo' ); ?></button>
					<span aria-hidden="true">·</span>
					<button type="button" class="button-link" data-catazilo-specs-all="close"><?php esc_html_e( 'Collapse all', 'catazilo' ); ?></button>
				</div>
			</div>
			<?php
			foreach ( $attributes as $attribute ) {
				$taxonomy = Attribute_Registry::taxonomy( $attribute['slug'] );
				$terms    = taxonomy_exists( $taxonomy ) ? get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
					)
				) : array();
				if ( is_wp_error( $terms ) ) {
					$terms = array();
				}
				// Natural order ("2 mm, 4.5 mm, 10 mm"), the same as the catalog filters.
				$terms = Filter_Sidebar::sort_terms( $terms, 'asc' );

				$selected = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
				$selected = is_wp_error( $selected ) ? array() : array_map( 'intval', $selected );
				$visible  = Attribute_Registry::is_visible_for_product( $post->ID, $attribute );
				$slug     = (string) $attribute['slug'];
				$uid      = 'catazilo-spec-' . sanitize_html_class( $slug );
				$names    = array();
				foreach ( $terms as $term ) {
					if ( in_array( (int) $term->term_id, $selected, true ) ) {
						$names[] = $term->name;
					}
				}
				$open = ! empty( $selected ) || count( $attributes ) <= 3;
				?>
				<section class="catazilo-spec-card<?php echo $open ? ' is-open' : ''; ?><?php echo $selected ? ' has-selection' : ''; ?>" data-catazilo-spec aria-labelledby="<?php echo esc_attr( $uid ); ?>-name">
					<div class="catazilo-spec-head">
						<button type="button" class="catazilo-spec-toggle" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $uid ); ?>-body">
							<span class="catazilo-spec-chevron" aria-hidden="true"></span>
							<span class="catazilo-spec-title">
								<span class="catazilo-spec-name" id="<?php echo esc_attr( $uid ); ?>-name"><?php echo esc_html( $attribute['name'] ); ?></span>
								<span class="catazilo-spec-summary" data-catazilo-spec-summary><?php echo esc_html( implode( ', ', $names ) ); ?></span>
							</span>
							<span class="catazilo-spec-count" data-catazilo-spec-count data-zero="<?php esc_attr_e( 'None selected', 'catazilo' ); ?>" data-one="<?php esc_attr_e( '1 selected', 'catazilo' ); ?>" data-many="<?php /* translators: %d: number of selected values. */ esc_attr_e( '%d selected', 'catazilo' ); ?>"></span>
						</button>
						<label class="catazilo-switch">
							<input type="checkbox" role="switch" name="catazilo_attribute_visible[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( $visible ); ?> />
							<span class="catazilo-switch-track" aria-hidden="true"></span>
							<span class="catazilo-switch-label"><?php esc_html_e( 'Visible on Product Page', 'catazilo' ); ?></span>
						</label>
					</div>
					<div class="catazilo-spec-body" id="<?php echo esc_attr( $uid ); ?>-body"<?php echo $open ? '' : ' hidden'; ?>>
						<?php if ( count( $terms ) > 10 ) : ?>
							<div class="catazilo-spec-search-wrap">
								<span class="dashicons dashicons-search" aria-hidden="true"></span>
								<input type="search" class="catazilo-spec-search" autocomplete="off" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: attribute name. */ __( 'Search %s values…', 'catazilo' ), $attribute['name'] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: attribute name. */ __( 'Search %s values', 'catazilo' ), $attribute['name'] ) ); ?>" />
							</div>
						<?php endif; ?>
						<div class="catazilo-spec-options" role="group" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: attribute name. */ __( '%s values', 'catazilo' ), $attribute['name'] ) ); ?>" data-field-name="<?php echo esc_attr( 'catazilo_attribute_terms[' . $slug . '][]' ); ?>"<?php echo $terms ? '' : ' hidden'; ?>>
							<?php foreach ( $terms as $term ) : ?>
								<label class="catazilo-spec-option" data-name="<?php echo esc_attr( strtolower( remove_accents( $term->name ) ) ); ?>">
									<input type="checkbox" name="catazilo_attribute_terms[<?php echo esc_attr( $slug ); ?>][]" value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $selected, true ) ); ?> />
									<span><?php echo esc_html( $term->name ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="catazilo-spec-empty" hidden><?php esc_html_e( 'No matching values.', 'catazilo' ); ?></p>
						<p class="catazilo-spec-none"<?php echo $terms ? ' hidden' : ''; ?>><?php esc_html_e( 'No values yet. Add the first ones below.', 'catazilo' ); ?></p>
						<div class="catazilo-spec-add">
							<button type="button" class="button-link catazilo-spec-add-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $uid ); ?>-add">
								<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
								<?php esc_html_e( 'Add new values', 'catazilo' ); ?>
							</button>
							<div class="catazilo-spec-add-panel" id="<?php echo esc_attr( $uid ); ?>-add" hidden>
								<label for="catazilo-new-<?php echo esc_attr( $slug ); ?>"><?php esc_html_e( 'New values, one per line', 'catazilo' ); ?></label>
								<textarea id="catazilo-new-<?php echo esc_attr( $slug ); ?>" name="catazilo_attribute_new[<?php echo esc_attr( $slug ); ?>]" rows="3" class="large-text" placeholder="<?php esc_attr_e( "e.g.\n5 mm\n6 mm", 'catazilo' ); ?>"></textarea>
								<div class="catazilo-spec-add-row">
									<button type="button" class="button button-secondary catazilo-spec-add-btn" data-attribute="<?php echo esc_attr( $slug ); ?>"><?php esc_html_e( 'Add', 'catazilo' ); ?></button>
									<span class="catazilo-spec-add-status" role="status" aria-live="polite"></span>
								</div>
								<p class="description"><?php esc_html_e( 'Add creates the values right away and ticks them for this product; no page reload. Existing values with the same name are reused, never duplicated. Remember to Update the product to save the selection.', 'catazilo' ); ?></p>
							</div>
						</div>
					</div>
					<?php // Last field of the card: proves the whole card was submitted. ?>
					<input type="hidden" name="catazilo_attribute_present[<?php echo esc_attr( $slug ); ?>]" value="1" />
				</section>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Save gallery images and specification assignments.
	 *
	 * @param int      $post_id Product ID.
	 * @param \WP_Post $post    Product.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		unset( $post );

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['catazilo_product_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['catazilo_product_meta_nonce'] ) ), 'catazilo_save_product_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Only fields that were actually submitted are saved. A form posted
		// before the page finished loading (or a box removed by another plugin)
		// must never be read as "remove every gallery image / specification".
		if ( isset( $_POST['catazilo_gallery_ids'] ) ) {
			$gallery = catazilo_sanitize_gallery_ids( wp_unslash( $_POST['catazilo_gallery_ids'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- catazilo_sanitize_gallery_ids() keeps only positive attachment IDs.
			update_post_meta( $post_id, catazilo_meta_key( 'gallery_ids' ), $gallery );
		}

		$sku = sanitize_text_field( wp_unslash( $_POST['catazilo_sku'] ?? '' ) );
		if ( '' === $sku ) {
			delete_post_meta( $post_id, catazilo_meta_key( 'sku' ) );
		} else {
			update_post_meta( $post_id, catazilo_meta_key( 'sku' ), $sku );
		}

		$stored     = get_post_meta( $post_id, catazilo_meta_key( 'attribute_visibility' ), true );
		$visibility = is_array( $stored ) ? $stored : array();
		// Each specification card ends with a marker field: an attribute is
		// saved only when its whole card was submitted.
		$present = isset( $_POST['catazilo_attribute_present'] ) && is_array( $_POST['catazilo_attribute_present'] )
			? array_map( 'sanitize_key', array_keys( wp_unslash( $_POST['catazilo_attribute_present'] ) ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the keys are used, each through sanitize_key().
			: array();
		foreach ( Attribute_Registry::all() as $slug => $attribute ) {
			$taxonomy = Attribute_Registry::taxonomy( $slug );
			if ( ! taxonomy_exists( $taxonomy ) || ! in_array( sanitize_key( (string) $slug ), $present, true ) ) {
				continue;
			}

			$term_ids = array();
			if ( isset( $_POST['catazilo_attribute_terms'][ $slug ] ) && is_array( $_POST['catazilo_attribute_terms'][ $slug ] ) ) {
				$term_ids = array_map( 'absint', wp_unslash( $_POST['catazilo_attribute_terms'][ $slug ] ) );
			}

			$new_raw = isset( $_POST['catazilo_attribute_new'][ $slug ] ) ? sanitize_textarea_field( wp_unslash( $_POST['catazilo_attribute_new'][ $slug ] ) ) : '';
			$lines   = preg_split( '/\r\n|\r|\n/', $new_raw );
			if ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					$term_id = Attribute_Registry::ensure_term( $taxonomy, $line );
					if ( $term_id ) {
						$term_ids[] = $term_id;
					}
				}
			}

			$term_ids = array_values( array_unique( array_filter( $term_ids ) ) );
			wp_set_object_terms( $post_id, $term_ids, $taxonomy, false );
			$visibility[ $slug ] = empty( $_POST['catazilo_attribute_visible'][ $slug ] ) ? 0 : 1;
			unset( $attribute );
		}

		if ( $present ) {
			update_post_meta( $post_id, catazilo_meta_key( 'attribute_visibility' ), $visibility );
		}
	}

	/**
	 * Explain the featured image without replacing the native control.
	 *
	 * @param string $content Meta box HTML.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function featured_image_note( $content, $post_id ) {
		if ( catazilo_post_type() !== get_post_type( $post_id ) ) {
			return $content;
		}

		$note = '<p class="description">' . esc_html__( 'This is the primary product image used in catalogs, search results, and the product page.', 'catazilo' ) . '</p>';
		return $note . $content;
	}

	/**
	 * Keep pasted characters, including check marks, instead of HTML entity codes.
	 *
	 * @param array<string, mixed> $data    Post data.
	 * @param array<string, mixed> $postarr Raw post data.
	 * @return array<string, mixed>
	 */
	public static function preserve_description_characters( $data, $postarr ) {
		unset( $postarr );
		if ( catazilo_post_type() !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}
		// Character entities only: catazilo_decode_rich_text() never decodes
		// &lt; &gt; &amp;, so this runs safely after WordPress's own kses filter.
		foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
			if ( isset( $data[ $field ] ) && is_string( $data[ $field ] ) ) {
				$data[ $field ] = catazilo_decode_rich_text( $data[ $field ] );
			}
		}
		return $data;
	}

	/**
	 * Store unicode characters from the visual editor instead of entity codes.
	 *
	 * @param array<string, mixed> $init TinyMCE settings.
	 * @return array<string, mixed>
	 */
	public static function tinymce_keep_characters( $init ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || catazilo_post_type() !== $screen->post_type ) {
			return $init;
		}
		$init['entity_encoding'] = 'raw';
		return $init;
	}

	/**
	 * Show existing descriptions with their original characters in the editor.
	 *
	 * @param string $content Editor content.
	 * @return string
	 */
	public static function editor_keep_characters( $content ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || catazilo_post_type() !== $screen->post_type ) {
			return $content;
		}
		return catazilo_decode_rich_text( $content );
	}

	/**
	 * Explain why a product stayed in draft.
	 *
	 * @return void
	 */
	public static function title_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || catazilo_post_type() !== $screen->post_type ) {
			return;
		}
		if ( ! get_transient( 'catazilo_title_error_' . get_current_user_id() ) ) {
			return;
		}
		delete_transient( 'catazilo_title_error_' . get_current_user_id() );
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'A product title is required before the product can be published. The product was saved as a draft.', 'catazilo' ) . '</p></div>';
	}
}
