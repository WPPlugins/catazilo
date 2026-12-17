<?php
/**
 * [catazilo] — theme-independent catalog shortcode with scoped filters.
 *
 * Every instance has a fixed scope (brand, category, color, collection, tag,
 * any attribute). Visitor filters, search, sorting and pagination only ever
 * narrow that scope; the scope is re-applied on the server for every request
 * and its configuration is signed, so it cannot be widened from the browser.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode renderer and AJAX endpoint.
 */
class Catalog_Shortcode {
	/**
	 * Allowed orderby values (shortcode) and the matching sort keys.
	 *
	 * @var array<string, array<string, string>>
	 */
	const ORDERBY = array(
		'title'      => array(
			'ASC'  => 'title_asc',
			'DESC' => 'title_desc',
		),
		'date'       => array(
			'ASC'  => 'date_asc',
			'DESC' => 'date_desc',
		),
		'menu_order' => array(
			'ASC'  => 'menu_order',
			'DESC' => 'menu_order',
		),
	);

	/**
	 * Instance counter for unique IDs on one page.
	 *
	 * @var int
	 */
	private static $instances = 0;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'catazilo', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_catazilo_hub', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_catazilo_hub', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_catazilo_hub_preview', array( __CLASS__, 'ajax_preview' ) );
	}

	/**
	 * Default shortcode attributes.
	 *
	 * @return array<string, string>
	 */
	public static function defaults() {
		return array(
			'brand'         => '',
			'category'      => '',
			'color'         => '',
			'collection'    => '',
			'tag'           => '',
			'filters'       => 'yes',
			'search'        => 'yes',
			'sorting'       => 'yes',
			'limit'         => '',
			'columns'       => '3',
			'layout'        => '',
			'order'         => '',
			'orderby'       => '',
			'container'     => 'boxed',
			'max_width'     => '',
			'pagination'    => 'yes',
			'filter_sort'   => '',
			'show_excerpt'  => '',
			'show_category' => '',
		);
	}

	/**
	 * Normalize raw shortcode attributes into a safe configuration.
	 *
	 * @param array<string, mixed>|string $raw Raw attributes.
	 * @return array<string, mixed>
	 */
	public static function normalize( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$settings = catazilo_get_settings();
		$atts     = shortcode_atts( self::defaults(), $raw, 'catazilo' );

		$bool = static function ( $value, $fallback ) {
			$value = strtolower( trim( (string) $value ) );
			if ( '' === $value ) {
				return $fallback;
			}
			return in_array( $value, array( '1', 'true', 'yes', 'on' ), true );
		};

		// layout="" picks a card design: minimal, modern, editorial or showcase.
		$layout = catazilo_resolve_card_style( (string) $atts['layout'] );

		$orderby = sanitize_key( (string) $atts['orderby'] );
		$order   = strtoupper( sanitize_key( (string) $atts['order'] ) );
		$sort    = $settings['default_sort'];
		if ( isset( self::ORDERBY[ $orderby ] ) ) {
			if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
				$order = 'date' === $orderby ? 'DESC' : 'ASC';
			}
			$sort = self::ORDERBY[ $orderby ][ $order ];
		} elseif ( isset( catazilo_sort_options()[ $orderby ] ) ) {
			$sort = $orderby; // Sort keys (title_asc, date_desc, ...) are accepted too.
		}

		$max_width = strtolower( trim( (string) $atts['max_width'] ) );
		if ( '' === $max_width ) {
			$max_width = max( 320, min( 2560, absint( $settings['hub_max_width'] ?? 1280 ) ) ) . 'px';
		} elseif ( preg_match( '/^\d{2,4}$/', $max_width ) ) {
			$max_width .= 'px';
		} elseif ( ! preg_match( '/^\d{1,4}(\.\d+)?(px|rem|em|%|vw|ch)$/', $max_width ) ) {
			$max_width = '1280px';
		}

		$filter_sort = strtolower( (string) $atts['filter_sort'] );

		$config = array(
			'scope'         => self::scope_from_atts( $atts, $raw ),
			'filters'       => $bool( $atts['filters'], true ),
			'search'        => $bool( $atts['search'], true ),
			'sorting'       => $bool( $atts['sorting'], true ),
			'limit'         => catazilo_products_per_page( absint( $atts['limit'] ) ),
			'columns'       => max( 1, min( 6, absint( $atts['columns'] ) ? absint( $atts['columns'] ) : 3 ) ),
			'layout'        => $layout,
			'sort'          => $sort,
			'container'     => 'full' === strtolower( (string) $atts['container'] ) || 'full-width' === strtolower( (string) $atts['container'] ) ? 'full' : 'boxed',
			'max_width'     => $max_width,
			'pagination'    => $bool( $atts['pagination'], true ),
			'filter_sort'   => in_array( $filter_sort, array( 'asc', 'desc' ), true ) ? $filter_sort : '',
			'show_excerpt'  => $bool( $atts['show_excerpt'], (bool) $settings['show_card_excerpt'] ),
			'show_category' => $bool( $atts['show_category'], (bool) $settings['show_card_category'] ),
		);

		/**
		 * Filters the normalized [catazilo] configuration.
		 *
		 * @param array<string, mixed> $config Configuration.
		 * @param array<string, mixed> $raw    Raw shortcode attributes.
		 */
		return apply_filters( 'catazilo_hub_config', $config, $raw );
	}

	/**
	 * Fixed taxonomy scope: taxonomy => list of term slugs. Values in one
	 * attribute are alternatives (OR); different attributes combine with AND.
	 *
	 * Unknown terms or attributes are kept as an impossible match so a
	 * typo shows no products instead of the whole catalog.
	 *
	 * @param array<string, string> $atts Normalized known attributes.
	 * @param array<string, mixed>  $raw  Raw attributes (for attribute slugs).
	 * @return array<string, string[]>
	 */
	private static function scope_from_atts( $atts, $raw ) {
		$scope = array();
		$add   = static function ( $taxonomy, $value ) use ( &$scope ) {
			$slugs = array_values( array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', (string) $value ) ) ) ) );
			if ( ! $slugs ) {
				return;
			}
			$scope[ $taxonomy ] = isset( $scope[ $taxonomy ] ) ? array_values( array_unique( array_merge( $scope[ $taxonomy ], $slugs ) ) ) : $slugs;
		};

		$add( catazilo_taxonomy( 'brand' ), $atts['brand'] );
		$add( catazilo_taxonomy( 'category' ), $atts['category'] );
		$add( catazilo_taxonomy( 'tag' ), $atts['tag'] );

		// "color" and "collection" resolve to attributes with that slug when one
		// exists. Without a Color attribute nothing can match a color, so the
		// scope stays impossible rather than ignored.
		if ( '' !== trim( (string) $atts['color'] ) ) {
			$color = Attribute_Registry::get( 'color' ) ? 'color' : ( Attribute_Registry::get( 'colour' ) ? 'colour' : '' );
			$add( Attribute_Registry::taxonomy( '' !== $color ? $color : 'color' ), $atts['color'] );
		}
		if ( '' !== trim( (string) $atts['collection'] ) ) {
			$add( Attribute_Registry::get( 'collection' ) ? Attribute_Registry::taxonomy( 'collection' ) : catazilo_taxonomy( 'category' ), $atts['collection'] );
		}

		// Any other attribute by its slug, e.g. thickness="5-mm".
		$known = array_keys( self::defaults() );
		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $key ) || in_array( $key, $known, true ) || ! is_scalar( $value ) ) {
				continue;
			}
			$slug = sanitize_title( $key );
			if ( '' !== $slug && Attribute_Registry::get( $slug ) ) {
				$add( Attribute_Registry::taxonomy( $slug ), (string) $value );
			}
		}

		return $scope;
	}

	/**
	 * Tax query for the fixed scope.
	 *
	 * @param array<string, string[]> $scope Scope.
	 * @return array<int|string, mixed>
	 */
	private static function scope_tax_query( $scope ) {
		$tax_query = array();
		foreach ( $scope as $taxonomy => $slugs ) {
			$ids = array();
			if ( taxonomy_exists( $taxonomy ) ) {
				foreach ( $slugs as $slug ) {
					$term = get_term_by( 'slug', $slug, $taxonomy );
					if ( ! $term instanceof \WP_Term ) {
						// Attribute terms are often written by name ("Beige").
						$term = get_term_by( 'name', $slug, $taxonomy );
					}
					if ( $term instanceof \WP_Term ) {
						$ids[] = (int) $term->term_id;
					}
				}
			}
			$tax_query[] = array(
				'taxonomy'         => taxonomy_exists( $taxonomy ) ? $taxonomy : catazilo_taxonomy( 'brand' ),
				'field'            => 'term_id',
				// No valid term: an ID that cannot exist keeps the result empty.
				'terms'            => $ids ? $ids : array( 0 ),
				'operator'         => 'IN',
				'include_children' => catazilo_taxonomy( 'category' ) === $taxonomy,
			);
		}
		return $tax_query;
	}

	/**
	 * Visitor filters for this instance, read from the request.
	 *
	 * @param string $instance Instance ID.
	 * @param bool   $ajax     Whether this is the AJAX endpoint.
	 * @return array{filters: array<string, mixed>, page: int}
	 */
	private static function request_state( $instance, $ajax ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only public filtering.
		$requested = isset( $_GET['cz_instance'] ) ? sanitize_key( wp_unslash( $_GET['cz_instance'] ) ) : '';
		$own       = $ajax || ( '' !== $requested && $requested === $instance );
		$filters   = $own ? catazilo_current_filters() : self::empty_filters();
		$page = $own && isset( $_GET['cz_page'] ) ? max( 1, absint( $_GET['cz_page'] ) ) : 1;
		// phpcs:enable
		return array(
			'filters' => $filters,
			'page'    => $page,
		);
	}

	/**
	 * Filter values with nothing selected.
	 *
	 * @return array<string, mixed>
	 */
	private static function empty_filters() {
		return array(
			'cz_q'          => '',
			'cz_sku'        => '',
			'cz_cat'        => '',
			'cz_tag'        => array(),
			'cz_brand'     => array(),
			'cz_category' => array(),
			'orderby'        => '',
			'cz_attr'       => array(),
		);
	}

	/**
	 * Admin: number of products a generated shortcode would show.
	 *
	 * @return void
	 */
	public static function ajax_preview() {
		if ( ! check_ajax_referer( 'catazilo_hub_preview', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'catazilo' ) ), 403 );
		}
		$raw    = isset( $_POST['atts'] ) && is_array( $_POST['atts'] ) ? wp_unslash( $_POST['atts'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by clean_raw() and normalize().
		$config = self::normalize( self::clean_raw( $raw ) );
		$args   = self::query_args( $config, self::empty_filters(), 1 );
		$args['fields']         = 'ids';
		$args['posts_per_page'] = 1;
		$query                  = new \WP_Query( $args );
		wp_send_json_success( array( 'total' => (int) $query->found_posts ) );
	}

	/**
	 * Query arguments for scope + visitor filters.
	 *
	 * @param array<string, mixed> $config  Configuration.
	 * @param array<string, mixed> $filters Visitor filters.
	 * @param int                  $page    Page number.
	 * @return array<string, mixed>
	 */
	public static function query_args( $config, $filters, $page ) {
		$sort  = '' !== $filters['orderby'] ? $filters['orderby'] : $config['sort'];
		$order = catazilo_sort_query_args( $sort );

		$tax_query = self::scope_tax_query( $config['scope'] );

		if ( ! empty( $filters['cz_brand'] ) ) {
			$tax_query[] = array(
				'taxonomy' => catazilo_taxonomy( 'brand' ),
				'field'    => 'slug',
				'terms'    => $filters['cz_brand'],
				'operator' => 'IN',
			);
		}
		if ( ! empty( $filters['cz_category'] ) ) {
			$tax_query[] = array(
				'taxonomy'         => catazilo_taxonomy( 'category' ),
				'field'            => 'slug',
				'terms'            => array( reset( $filters['cz_category'] ) ),
				'include_children' => false,
				'operator'         => 'IN',
			);
		}
		if ( ! empty( $filters['cz_tag'] ) ) {
			$tax_query[] = array(
				'taxonomy' => catazilo_taxonomy( 'tag' ),
				'field'    => 'slug',
				'terms'    => $filters['cz_tag'],
				'operator' => 'IN',
			);
		}
		foreach ( (array) $filters['cz_attr'] as $slug => $term_slugs ) {
			$attribute = Attribute_Registry::get( $slug );
			$taxonomy  = Attribute_Registry::taxonomy( $slug );
			if ( ! $attribute || empty( $attribute['filterable'] ) || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $term_slugs,
				'operator' => 'IN',
			);
		}

		$args = array(
			'post_type'           => catazilo_post_type(),
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => $config['limit'],
			'paged'               => max( 1, (int) $page ),
			'orderby'             => $order['orderby'],
			'order'               => $order['order'],
			'ignore_sticky_posts' => true,
		);
		if ( $tax_query ) {
			$tax_query['relation'] = 'AND';
			$args['tax_query']     = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( '' !== $filters['cz_q'] ) {
			$args['s']                    = $filters['cz_q'];
			$args['catazilo_extend_search'] = true;
		}

		/**
		 * Filters [catazilo] query arguments. The fixed scope is re-applied
		 * afterwards, so a filter can narrow but never widen it.
		 *
		 * @param array<string, mixed> $args   Query arguments.
		 * @param array<string, mixed> $config Configuration.
		 */
		$filtered = apply_filters( 'catazilo_hub_query_args', $args, $config );
		if ( is_array( $filtered ) ) {
			$scope_query = self::scope_tax_query( $config['scope'] );
			if ( $scope_query ) {
				$existing                = isset( $filtered['tax_query'] ) && is_array( $filtered['tax_query'] ) ? $filtered['tax_query'] : array();
				$filtered['tax_query']   = array_merge( array( 'relation' => 'AND' ), $scope_query, array( $existing ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			}
			$filtered['post_type']   = catazilo_post_type();
			$filtered['post_status'] = 'publish';
			$filtered['has_password'] = false;
			$args                    = $filtered;
		}
		return $args;
	}

	/**
	 * Sign a configuration so AJAX requests cannot change the scope.
	 *
	 * @param string $encoded Encoded configuration.
	 * @return string
	 */
	private static function sign( $encoded ) {
		return hash_hmac( 'sha256', $encoded, wp_salt( 'nonce' ) . '|catazilo_hub' );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$config   = self::normalize( $atts );
		$instance = 'catazilo-' . ( ++self::$instances );
		$state    = self::request_state( $instance, false );
		$page_url = self::current_url();

		catazilo_enqueue_frontend( false, true );
		return self::render( $config, $instance, $state['filters'], $state['page'], $page_url, is_array( $atts ) ? $atts : array() );
	}

	/**
	 * Current front-end address without plugin parameters.
	 *
	 * @return string
	 */
	private static function current_url() {
		return remove_query_arg( self::plugin_params(), catazilo_current_url() );
	}

	/**
	 * Query parameters used by the hub.
	 *
	 * @return string[]
	 */
	private static function plugin_params() {
		return array( 'cz_instance', 'cz_page', 'cz_q', 'cz_sku', 'cz_cat', 'cz_tag', 'cz_brand', 'cz_category', 'cz_attr', 'orderby', 'cz_category_form' );
	}

	/**
	 * AJAX: render one instance with the requested filters.
	 *
	 * @return void
	 */
	public static function ajax() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public read-only endpoint; the configuration is HMAC-signed.
		$encoded  = isset( $_GET['config'] ) ? sanitize_text_field( wp_unslash( $_GET['config'] ) ) : '';
		$sig      = isset( $_GET['sig'] ) ? sanitize_key( wp_unslash( $_GET['sig'] ) ) : '';
		$instance = isset( $_GET['instance'] ) ? sanitize_key( wp_unslash( $_GET['instance'] ) ) : '';
		$page_url = isset( $_GET['page_url'] ) ? esc_url_raw( wp_unslash( $_GET['page_url'] ) ) : '';
		// phpcs:enable
		if ( '' === $encoded || ! hash_equals( self::sign( $encoded ), $sig ) || ! preg_match( '/^catazilo-\d{1,4}$/', $instance ) ) {
			wp_send_json_error( array( 'message' => __( 'This catalog could not be refreshed. Reload the page.', 'catazilo' ) ), 400 );
		}
		$raw = json_decode( (string) base64_decode( $encoded, true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'This catalog could not be refreshed. Reload the page.', 'catazilo' ) ), 400 );
		}
		$page_url = wp_validate_redirect( $page_url, home_url( '/' ) );
		$page_url = remove_query_arg( self::plugin_params(), $page_url );
		$config   = self::normalize( $raw );
		$state    = self::request_state( $instance, true );

		nocache_headers();
		wp_send_json_success(
			array(
				'html' => self::render( $config, $instance, $state['filters'], $state['page'], $page_url, $raw ),
			)
		);
	}

	/**
	 * Render a complete instance.
	 *
	 * @param array<string, mixed> $config   Configuration.
	 * @param string               $instance Instance ID.
	 * @param array<string, mixed> $filters  Visitor filters.
	 * @param int                  $page     Page.
	 * @param string               $page_url Address of the page holding the shortcode.
	 * @param array<string, mixed> $raw      Raw shortcode attributes (signed for AJAX).
	 * @return string
	 */
	public static function render( $config, $instance, $filters, $page, $page_url, $raw = array() ) {
		if ( ! $config['filters'] ) {
			// Without the sidebar the visitor can only sort and page.
			$filters['cz_brand']     = array();
			$filters['cz_category'] = array();
			$filters['cz_tag']        = array();
			$filters['cz_attr']       = array();
		}
		if ( ! $config['search'] || ! $config['filters'] ) {
			$filters['cz_q'] = '';
		}

		$args  = self::query_args( $config, $filters, $page );
		$query = new \WP_Query( $args );
		if ( $page > 1 && ! $query->have_posts() && $query->max_num_pages >= 1 ) {
			$page  = 1;
			$args  = self::query_args( $config, $filters, 1 );
			$query = new \WP_Query( $args );
		}

		$counts    = array();
		$available = null;
		if ( $config['filters'] ) {
			$counts    = Filter_Sidebar::term_counts( $args );
			$available = array();
			foreach ( Filter_Sidebar::filter_taxonomies() as $taxonomy ) {
				$available[ $taxonomy ] = array_map( 'intval', array_keys( $counts[ $taxonomy ] ?? array() ) );
			}
		}

		$encoded   = base64_encode( (string) wp_json_encode( self::clean_raw( $raw ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$sidebar   = $instance . '-filters';
		$classes   = array( 'catazilo-archive', 'catazilo-wrap', 'catazilo-shop', 'catazilo-shop--' . $config['layout'], 'catazilo-hub', 'catazilo-hub--' . $config['container'] );
		$classes[] = 'catazilo-catalog';
		$classes[] = $config['filters'] ? 'catazilo-hub--has-filters' : 'catazilo-hub--no-filters';
		// Inline so a theme layout rule (for example a block theme's constrained content
		// width) cannot shrink the catalog below the configured width.
		$style     = 'boxed' === $config['container'] ? '--catazilo-container-width:' . $config['max_width'] . ';width:100%;max-width:' . $config['max_width'] . ';margin-left:auto;margin-right:auto;' : 'width:100%;max-width:none;';
		$base_args = array_merge( array( 'cz_instance' => $instance ), self::filter_query_args( $filters ) );

		ob_start();
		?>
		<div id="<?php echo esc_attr( $instance ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>" data-catazilo-hub="<?php echo esc_attr( $instance ); ?>" data-hub-config="<?php echo esc_attr( $encoded ); ?>" data-hub-sig="<?php echo esc_attr( self::sign( $encoded ) ); ?>" data-hub-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-page-url="<?php echo esc_url( $page_url ); ?>">
			<?php
			if ( $config['filters'] ) {
				echo Filter_Sidebar::mobile_toggle( $sidebar ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_ui() in Filter_Sidebar::mobile_toggle().
			}
			?>
			<div class="catazilo-shop-body">
				<?php if ( $config['filters'] ) : ?>
					<aside class="catazilo-sidebar" id="<?php echo esc_attr( $sidebar ); ?>" aria-label="<?php esc_attr_e( 'Product filters', 'catazilo' ); ?>">
						<?php echo Filter_Sidebar::drawer_head(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- catazilo_kses_ui() in Filter_Sidebar::drawer_head(). ?>
						<?php
						$hidden = array( 'cz_instance' => $instance );
						if ( '' !== $filters['orderby'] ) {
							$hidden['orderby'] = $filters['orderby'];
						}
						$locked = array_keys( $config['scope'] );
						$sidebar_args = array(
							'action'      => $page_url,
							'filters'     => $filters,
							'counts'      => $counts,
							'available'   => $available,
							'hidden'      => $hidden,
							'locked'      => $locked,
							'instance'    => $instance,
							'reset_url'   => $page_url,
							'direction'   => $config['filter_sort'],
							'show_search' => $config['search'],
						);
						echo Filter_Sidebar::sidebar_form( $sidebar_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filter_Sidebar::sidebar_form() escapes every value it prints (esc_attr, esc_html, esc_url).
						?>
					</aside>
				<?php endif; ?>
				<div class="catazilo-shop-main">
					<?php if ( $query->have_posts() ) : ?>
						<div class="catazilo-shop-bar">
							<p class="catazilo-result-count" role="status"><?php echo esc_html( self::result_count( $query, $page, $config['limit'] ) ); ?></p>
							<?php if ( $config['sorting'] ) : ?>
								<form class="catazilo-sort" method="get" action="<?php echo esc_url( $page_url ); ?>">
									<?php foreach ( self::flatten( array_diff_key( $base_args, array( 'orderby' => 1 ) ) ) as $hidden_name => $hidden_value ) : ?>
										<input type="hidden" name="<?php echo esc_attr( $hidden_name ); ?>" value="<?php echo esc_attr( $hidden_value ); ?>" />
									<?php endforeach; ?>
									<label>
										<span class="catazilo-sr-only"><?php esc_html_e( 'Sort products', 'catazilo' ); ?></span>
										<select name="orderby">
											<?php foreach ( catazilo_sort_options() as $key => $label ) : ?>
												<option value="<?php echo esc_attr( $key ); ?>" <?php selected( '' !== $filters['orderby'] ? $filters['orderby'] : $config['sort'], $key ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
									<noscript><button type="submit" class="catazilo-sort-submit"><?php esc_html_e( 'Sort', 'catazilo' ); ?></button></noscript>
								</form>
							<?php endif; ?>
						</div>
						<?php
						$grid_args = array(
							'columns'       => $config['columns'],
							'show_excerpt'  => $config['show_excerpt'],
							'show_category' => $config['show_category'],
							'card_style'    => $config['layout'],
						);
						echo Product_Presenter::grid( $query, $grid_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Product cards are rendered by templates that escape every value.
						?>
						<?php if ( $config['pagination'] && $query->max_num_pages > 1 ) : ?>
							<nav class="catazilo-pagination" aria-label="<?php esc_attr_e( 'Products pagination', 'catazilo' ); ?>">
								<?php
								echo wp_kses_post(
									(string) paginate_links(
										array(
											'base'      => str_replace( '999999999', '%#%', add_query_arg( urlencode_deep( array_merge( $base_args, array( 'cz_page' => 999999999 ) ) ), $page_url ) ),
											'format'    => '',
											'current'   => $page,
											'total'     => (int) $query->max_num_pages,
											'type'      => 'list',
											'prev_text' => __( 'Previous', 'catazilo' ),
											'next_text' => __( 'Next', 'catazilo' ),
										)
									)
								);
								?>
							</nav>
						<?php endif; ?>
					<?php else : ?>
						<?php wp_reset_postdata(); ?>
						<p class="catazilo-empty" role="status"><?php esc_html_e( 'No products found.', 'catazilo' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Shortcode attributes reduced to scalar strings for signing.
	 *
	 * @param array<string, mixed> $raw Raw attributes.
	 * @return array<string, string>
	 */
	private static function clean_raw( $raw ) {
		$clean = array();
		foreach ( (array) $raw as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) && strlen( $key ) <= 40 ) {
				$clean[ sanitize_key( $key ) ] = substr( sanitize_text_field( (string) $value ), 0, 4000 );
			}
		}
		ksort( $clean );
		return $clean;
	}

	/**
	 * Visitor filter values as query arguments.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	private static function filter_query_args( $filters ) {
		$args = array();
		foreach ( array( 'cz_q', 'cz_brand', 'cz_category', 'cz_tag', 'orderby' ) as $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$args[ $key ] = $filters[ $key ];
			}
		}
		if ( ! empty( $filters['cz_attr'] ) ) {
			$args['cz_attr'] = $filters['cz_attr'];
		}
		return $args;
	}

	/**
	 * Flatten nested query arguments into name => value pairs for hidden inputs.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param string               $prefix Name prefix.
	 * @return array<string, string>
	 */
	private static function flatten( $args, $prefix = '' ) {
		$out = array();
		foreach ( $args as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
			if ( is_array( $value ) ) {
				if ( array_values( $value ) === $value && ! array_filter( $value, 'is_array' ) ) {
					foreach ( $value as $i => $item ) {
						$out[ $name . '[' . $i . ']' ] = (string) $item;
					}
				} else {
					$out = array_merge( $out, self::flatten( $value, $name ) );
				}
			} else {
				$out[ $name ] = (string) $value;
			}
		}
		return $out;
	}

	/**
	 * "Showing 1–12 of 40 results".
	 *
	 * @param \WP_Query $query Query.
	 * @param int       $page  Page.
	 * @param int       $per   Per page.
	 * @return string
	 */
	private static function result_count( $query, $page, $per ) {
		$total = (int) $query->found_posts;
		if ( $total < 1 ) {
			return __( 'Showing 0 results', 'catazilo' );
		}
		if ( 1 === $total ) {
			return __( 'Showing the single result', 'catazilo' );
		}
		if ( $total <= $per ) {
			/* translators: %d: number of results. */
			return sprintf( __( 'Showing all %d results', 'catazilo' ), $total );
		}
		$first = ( ( $page - 1 ) * $per ) + 1;
		$last  = min( $total, $page * $per );
		/* translators: 1: first result, 2: last result, 3: total results. */
		return sprintf( __( 'Showing %1$d–%2$d of %3$d results', 'catazilo' ), $first, $last, $total );
	}
}
