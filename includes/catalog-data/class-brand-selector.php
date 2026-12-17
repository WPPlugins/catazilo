<?php
/**
 * Checkbox brand selector for the product editor.
 *
 * Brands are a non-hierarchical taxonomy, which WordPress edits with a
 * tag-style text box by default. This box lists every brand as a checkbox,
 * with search and an inline "Add new brand" control. Term relationships are
 * unchanged; only the editing control differs.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brand meta box.
 */
class Brand_Selector {
	/**
	 * Brand taxonomy.
	 *
	 * @return string
	 */
	public static function taxonomy() {
		return catazilo_taxonomy( 'brand' );
	}

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_catazilo_add_brand', array( __CLASS__, 'ajax_add' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Accept checkbox IDs from this box and comma-separated names from Quick
	 * Edit, which still posts the taxonomy as text.
	 *
	 * @param string       $taxonomy Taxonomy.
	 * @param array|string $terms    Raw input.
	 * @return array<int, int|string>|string
	 */
	public static function sanitize( $taxonomy, $terms ) {
		if ( is_array( $terms ) ) {
			return array_values( array_filter( array_map( 'intval', $terms ) ) );
		}
		if ( ! function_exists( 'taxonomy_meta_box_sanitize_cb_input' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		return taxonomy_meta_box_sanitize_cb_input( $taxonomy, (string) $terms );
	}

	/**
	 * All brands sorted A to Z.
	 *
	 * @return \WP_Term[]
	 */
	private static function all_brands() {
		$terms = get_terms(
			array(
				'taxonomy'   => self::taxonomy(),
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		usort(
			$terms,
			static function ( $a, $b ) {
				$result = Filter_Sidebar::compare_text( $a->name, $b->name );
				return 0 === $result ? ( (int) $a->term_id <=> (int) $b->term_id ) : $result;
			}
		);
		return $terms;
	}

	/**
	 * Meta box output.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function render( $post ) {
		$taxonomy = get_taxonomy( self::taxonomy() );
		if ( ! $taxonomy ) {
			return;
		}
		$can_assign = current_user_can( $taxonomy->cap->assign_terms );
		$can_create = current_user_can( $taxonomy->cap->edit_terms );
		$assigned   = wp_get_object_terms( $post->ID, self::taxonomy(), array( 'fields' => 'ids' ) );
		$assigned   = is_wp_error( $assigned ) ? array() : array_map( 'intval', $assigned );
		$brands     = self::all_brands();
		$singular   = catazilo_catalog_label( 'vendor_singular' );
		$plural     = catazilo_catalog_label( 'vendor' );
		?>
		<div class="catazilo-brand-box" data-catazilo-brand-box>
			<?php // Keeps the field present when every box is unchecked, so all brands can be removed. ?>
			<input type="hidden" name="tax_input[<?php echo esc_attr( self::taxonomy() ); ?>][]" value="0" />
			<?php if ( count( $brands ) > 6 ) : ?>
				<p class="catazilo-brand-search-wrap">
					<label class="screen-reader-text" for="catazilo-brand-search"><?php echo esc_html( sprintf( /* translators: %s: brand label, plural. */ __( 'Search %s', 'catazilo' ), $plural ) ); ?></label>
					<input type="search" id="catazilo-brand-search" class="catazilo-brand-search widefat" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: brand label, plural. */ __( 'Search %s…', 'catazilo' ), strtolower( $plural ) ) ); ?>" autocomplete="off" />
				</p>
			<?php endif; ?>
			<ul class="catazilo-brand-list" role="group" aria-label="<?php echo esc_attr( $plural ); ?>" data-empty-text="<?php esc_attr_e( 'No matching brands.', 'catazilo' ); ?>">
				<?php foreach ( $brands as $brand ) : ?>
					<li data-name="<?php echo esc_attr( strtolower( remove_accents( $brand->name ) ) ); ?>">
						<label>
							<input type="checkbox" name="tax_input[<?php echo esc_attr( self::taxonomy() ); ?>][]" value="<?php echo esc_attr( (string) $brand->term_id ); ?>" <?php checked( in_array( (int) $brand->term_id, $assigned, true ) ); ?> <?php disabled( ! $can_assign ); ?> />
							<span><?php echo esc_html( $brand->name ); ?></span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="catazilo-brand-none"<?php echo $brands ? ' hidden' : ''; ?>><?php echo esc_html( sprintf( /* translators: %s: brand label, plural (lowercase). */ __( 'No %s yet.', 'catazilo' ), strtolower( $plural ) ) ); ?></p>
			<?php if ( $can_create ) : ?>
				<div class="catazilo-brand-add">
					<button type="button" class="button-link catazilo-brand-add-toggle" aria-expanded="false" aria-controls="catazilo-brand-add-panel">
						<?php echo esc_html( sprintf( /* translators: %s: brand label, singular. */ __( '+ Add New %s', 'catazilo' ), $singular ) ); ?>
					</button>
					<div class="catazilo-brand-add-panel" id="catazilo-brand-add-panel" hidden>
						<label for="catazilo-new-brand"><?php echo esc_html( sprintf( /* translators: %s: brand label, singular. */ __( 'New %s name', 'catazilo' ), strtolower( $singular ) ) ); ?></label>
						<div class="catazilo-brand-add-row">
							<input type="text" id="catazilo-new-brand" class="catazilo-new-brand" maxlength="200" autocomplete="off" aria-describedby="catazilo-brand-message" />
							<button type="button" class="button catazilo-brand-add-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'catazilo_add_brand' ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: brand label, singular. */ __( 'Add New %s', 'catazilo' ), $singular ) ); ?></button>
						</div>
					</div>
					<p class="catazilo-brand-message" id="catazilo-brand-message" role="status" aria-live="polite"></p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX: create a brand, or return the existing one with the same name.
	 *
	 * @return void
	 */
	public static function ajax_add() {
		if ( ! check_ajax_referer( 'catazilo_add_brand', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'catazilo' ) ), 403 );
		}
		$taxonomy = get_taxonomy( self::taxonomy() );
		if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->edit_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to add brands.', 'catazilo' ) ), 403 );
		}
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$name = trim( preg_replace( '/\s+/u', ' ', $name ) );
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Enter a brand name.', 'catazilo' ) ), 400 );
		}
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $name ) : strlen( $name ) ) > 200 ) {
			wp_send_json_error( array( 'message' => __( 'Brand names can be at most 200 characters long.', 'catazilo' ) ), 400 );
		}
		if ( '' === sanitize_title( $name ) ) {
			wp_send_json_error( array( 'message' => __( 'A brand name needs at least one letter or number.', 'catazilo' ) ), 400 );
		}

		// Duplicate check: same name ignoring case and accents, or same slug.
		$key = strtolower( remove_accents( $name ) );
		foreach ( self::all_brands() as $brand ) {
			if ( strtolower( remove_accents( $brand->name ) ) === $key || $brand->slug === sanitize_title( $name ) ) {
				wp_send_json_success(
					array(
						'id'      => (int) $brand->term_id,
						'name'    => $brand->name,
						'existed' => true,
						/* translators: %s: brand name. */
						'message' => sprintf( __( '"%s" already exists and is now selected.', 'catazilo' ), $brand->name ),
					)
				);
			}
		}

		$created = wp_insert_term( $name, self::taxonomy() );
		if ( is_wp_error( $created ) ) {
			wp_send_json_error( array( 'message' => $created->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'id'      => (int) $created['term_id'],
				'name'    => $name,
				'existed' => false,
				/* translators: %s: brand name. */
				'message' => sprintf( __( '"%s" was added and selected.', 'catazilo' ), $name ),
			)
		);
	}

	/**
	 * Script for search and inline creation on product edit screens.
	 *
	 * @return void
	 */
	public static function assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || catazilo_post_type() !== $screen->post_type || ! in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'catazilo-brand-box', CATAZILO_URL . 'assets/js/brand-selector.js', array(), CATAZILO_VERSION, true );
		wp_localize_script(
			'catazilo-brand-box',
			'cataziloBrandBox',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'taxonomy' => self::taxonomy(),
				'adding'   => __( 'Adding…', 'catazilo' ),
				'failed'   => __( 'The brand could not be added. Try again.', 'catazilo' ),
				'empty'    => __( 'Enter a brand name.', 'catazilo' ),
			)
		);
	}
}
