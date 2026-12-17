<?php
/**
 * Sidebar filter rendering, headings, value sorting and scoped term counts.
 *
 * One renderer is shared by the catalog archive and the [catazilo]
 * shortcode, so both produce identical markup (View More / View Less groups,
 * sticky search, counts and sorting).
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter sidebar helpers.
 */
class Filter_Sidebar {
	/**
	 * Length units and their size in millimetres. Longest spellings first so
	 * "mm" is never read as "m" and "mil" (1/1000 inch) never as "mm".
	 *
	 * @var array<string, float>
	 */
	const LENGTH_UNITS = array(
		'millimeters' => 1.0,
		'millimetres' => 1.0,
		'millimeter'  => 1.0,
		'millimetre'  => 1.0,
		'mm'          => 1.0,
		'centimeters' => 10.0,
		'centimetres' => 10.0,
		'centimeter'  => 10.0,
		'centimetre'  => 10.0,
		'cm'          => 10.0,
		'mils'        => 0.0254,
		'mil'         => 0.0254,
		'meters'      => 1000.0,
		'metres'      => 1000.0,
		'meter'       => 1000.0,
		'metre'       => 1000.0,
		'm'           => 1000.0,
		'inches'      => 25.4,
		'inch'        => 25.4,
		'in'          => 25.4,
		'"'           => 25.4,
		'feet'        => 304.8,
		'foot'        => 304.8,
		'ft'          => 304.8,
		"'"           => 304.8,
	);

	/*
	 * ---------------------------------------------------------------------
	 * Settings
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Number of options shown before "View More". Zero when View More is off.
	 *
	 * @return int
	 */
	public static function visible_count() {
		$settings = catazilo_get_settings();
		if ( empty( $settings['filter_view_more'] ) ) {
			return 0;
		}
		return max( 1, min( 50, (int) $settings['filter_visible_count'] ) );
	}

	/**
	 * Filter value order: asc (A to Z, default) or desc (Z to A).
	 *
	 * @param string $override Optional per-instance value.
	 * @return string
	 */
	public static function sort_direction( $override = '' ) {
		$override = strtolower( (string) $override );
		if ( in_array( $override, array( 'asc', 'desc' ), true ) ) {
			return $override;
		}
		$settings = catazilo_get_settings();
		return 'desc' === ( $settings['filter_sort_order'] ?? 'asc' ) ? 'desc' : 'asc';
	}

	/**
	 * Group heading: the optional prefix followed by the group name.
	 *
	 * An empty prefix is a valid, intentional value and is never replaced by a
	 * fallback. A custom attribute filter label is a complete heading and is
	 * used exactly as typed, without the prefix.
	 *
	 * @param string $name         Attribute or taxonomy label.
	 * @param string $custom_label Optional full heading set on the attribute.
	 * @return string
	 */
	public static function heading( $name, $custom_label = '' ) {
		$custom_label = trim( (string) $custom_label );
		if ( '' !== $custom_label ) {
			return $custom_label;
		}
		$name     = trim( (string) $name );
		$settings = catazilo_get_settings();
		$prefix   = trim( (string) ( $settings['filter_heading_prefix'] ?? '' ) );
		return '' === $prefix ? $name : $prefix . ' ' . $name;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Sorting
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Read a leading number, fraction, mixed number or measurement.
	 *
	 * Examples: "1/2" = 0.5, "7 1/4" = 7.25, "1-1/2" = 1.5, "1½" = 1.5,
	 * "7 3/2" = 8.5 (improper fractions are added mathematically),
	 * "12 mil" = 0.3048 mm, "5 mm", "7.5 in", "6 ft".
	 *
	 * @param string $label Term label.
	 * @return array{value: float, number: float, dimension: string, unit: string}|null
	 */
	public static function parse_measure( $label ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $label ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = strtr(
			$text,
			array(
				'½' => ' 1/2',
				'¼' => ' 1/4',
				'¾' => ' 3/4',
				'⅓' => ' 1/3',
				'⅔' => ' 2/3',
				'⅛' => ' 1/8',
				'⅜' => ' 3/8',
				'⅝' => ' 5/8',
				'⅞' => ' 7/8',
				'⅕' => ' 1/5',
				'⁄' => '/',
				'″' => '"',
				'”' => '"',
				'“' => '"',
				'′' => "'",
				'’' => "'",
				'‘' => "'",
			)
		);
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( '' === $text ) {
			return null;
		}

		$number = null;
		$rest   = '';
		if ( preg_match( '~^(\d+)(?:\s+|\s*-\s*)(\d+)\s*/\s*(\d+)~', $text, $m ) && (int) $m[3] > 0 ) {
			$number = (float) $m[1] + ( (float) $m[2] / (float) $m[3] );
			$rest   = substr( $text, strlen( $m[0] ) );
		} elseif ( preg_match( '~^(\d+)\s*/\s*(\d+)~', $text, $m ) && (int) $m[2] > 0 ) {
			$number = (float) $m[1] / (float) $m[2];
			$rest   = substr( $text, strlen( $m[0] ) );
		} elseif ( preg_match( '~^(\d*\.\d+|\d+(?:\.\d+)?)~', $text, $m ) ) {
			$number = (float) $m[1];
			$rest   = substr( $text, strlen( $m[0] ) );
		}

		if ( null === $number ) {
			return null;
		}

		$dimension = '';
		$unit      = '';
		$value     = $number;
		$units     = implode(
			'|',
			array_map(
				static function ( $u ) {
					return preg_quote( $u, '~' );
				},
				array_keys( self::LENGTH_UNITS )
			)
		);
		if ( preg_match( '~^\s*(' . $units . ')(?![a-z])~i', $rest, $u ) ) {
			$unit      = strtolower( $u[1] );
			$dimension = 'length';
			$value     = $number * self::LENGTH_UNITS[ $unit ];
		}

		return array(
			'value'     => $value,
			'number'    => $number,
			'dimension' => $dimension,
			'unit'      => $unit,
		);
	}

	/**
	 * Locale-aware, case-insensitive, natural text comparison.
	 *
	 * @param string $a First label.
	 * @param string $b Second label.
	 * @return int
	 */
	public static function compare_text( $a, $b ) {
		static $collator = false;
		if ( false === $collator ) {
			$collator = null;
			if ( class_exists( '\Collator' ) ) {
				try {
					$candidate = new \Collator( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
					$candidate->setAttribute( \Collator::NUMERIC_COLLATION, \Collator::ON );
					$candidate->setStrength( \Collator::SECONDARY );
					$collator = $candidate;
				} catch ( \Throwable $e ) {
					$collator = null;
				}
			}
		}
		$a = html_entity_decode( (string) $a, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$b = html_entity_decode( (string) $b, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $collator ) {
			$result = $collator->compare( $a, $b );
			if ( false !== $result ) {
				return (int) $result;
			}
		}
		return strnatcasecmp( remove_accents( $a ), remove_accents( $b ) );
	}

	/**
	 * Compare two labels for an ascending (A to Z / smallest first) order.
	 *
	 * Rules: measurable values come before plain text and are compared by
	 * their numeric value; lengths in different units are converted to
	 * millimetres first. Numbers without a unit are never compared with
	 * lengths: unitless numbers come first, then lengths. Text uses
	 * locale-aware natural ordering. Ties fall back to the label.
	 *
	 * @param string $a First label.
	 * @param string $b Second label.
	 * @return int
	 */
	public static function compare_labels( $a, $b ) {
		$ma = self::parse_measure( $a );
		$mb = self::parse_measure( $b );
		if ( $ma && $mb ) {
			if ( $ma['dimension'] !== $mb['dimension'] ) {
				return '' === $ma['dimension'] ? -1 : 1;
			}
			$diff = $ma['value'] - $mb['value'];
			if ( abs( $diff ) > 1e-9 ) {
				return $diff < 0 ? -1 : 1;
			}
			return self::compare_text( $a, $b );
		}
		if ( $ma ) {
			return -1;
		}
		if ( $mb ) {
			return 1;
		}
		return self::compare_text( $a, $b );
	}

	/**
	 * Sort terms A to Z or Z to A. Stable: equal labels keep term ID order.
	 *
	 * @param \WP_Term[] $terms     Terms.
	 * @param string     $direction asc|desc.
	 * @return \WP_Term[]
	 */
	public static function sort_terms( $terms, $direction = 'asc' ) {
		$terms = array_values( (array) $terms );
		$desc  = 'desc' === $direction;
		usort(
			$terms,
			static function ( $a, $b ) use ( $desc ) {
				$result = self::compare_labels( $a->name, $b->name );
				if ( $desc ) {
					$result = -$result;
				}
				if ( 0 === $result ) {
					$result = (int) $a->term_id <=> (int) $b->term_id;
				}
				return $result;
			}
		);
		return $terms;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Counts
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Taxonomies shown as sidebar filters.
	 *
	 * @return string[]
	 */
	public static function filter_taxonomies() {
		$taxonomies = array( catazilo_taxonomy( 'brand' ), catazilo_taxonomy( 'category' ), catazilo_taxonomy( 'tag' ) );
		foreach ( Attribute_Registry::all() as $attribute ) {
			if ( ! empty( $attribute['filterable'] ) ) {
				$taxonomy = Attribute_Registry::taxonomy( $attribute['slug'] );
				if ( taxonomy_exists( $taxonomy ) ) {
					$taxonomies[] = $taxonomy;
				}
			}
		}
		return array_values( array_unique( $taxonomies ) );
	}

	/**
	 * Count matching products per filter term for a full result set (not just
	 * one page). A product counts once per term.
	 *
	 * @param array<string, mixed> $query_args WP_Query arguments of the result set.
	 * @return array<string, array<int, int>> Taxonomy => term ID => count.
	 */
	public static function term_counts( $query_args ) {
		static $cache = array();

		$args                           = (array) $query_args;
		$args['post_type']              = catazilo_post_type();
		$args['post_status']            = 'publish';
		$args['fields']                 = 'ids';
		$args['posts_per_page']         = -1;
		$args['nopaging']               = true;
		$args['paged']                  = 1;
		$args['offset']                 = 0;
		$args['no_found_rows']          = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;
		$args['cache_results']          = false;
		unset( $args['posts_per_archive_page'], $args['orderby'], $args['order'] );
		$args['orderby'] = 'ID';
		$args['order']   = 'ASC';

		$key = md5( wp_json_encode( $args ) );
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$counts   = array();
		$matching = new \WP_Query( $args );
		$ids      = array_values( array_unique( array_map( 'intval', $matching->posts ) ) );
		if ( ! $ids ) {
			$cache[ $key ] = $counts;
			return $counts;
		}

		$taxonomies = self::filter_taxonomies();
		$seen       = array();
		// Chunks keep memory bounded and SQL IN clauses small on large catalogs.
		foreach ( array_chunk( $ids, 300 ) as $batch ) {
			$terms = wp_get_object_terms( $batch, $taxonomies, array( 'fields' => 'all_with_object_id' ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$taxonomy = $term->taxonomy;
				$tid      = (int) $term->term_id;
				$pid      = isset( $term->object_id ) ? (int) $term->object_id : 0;
				if ( ! $pid || isset( $seen[ $taxonomy ][ $tid ][ $pid ] ) ) {
					continue;
				}
				$seen[ $taxonomy ][ $tid ][ $pid ] = true;
				$counts[ $taxonomy ][ $tid ]       = ( $counts[ $taxonomy ][ $tid ] ?? 0 ) + 1;
			}
		}

		$cache[ $key ] = $counts;
		return $counts;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Rendering
	 * ---------------------------------------------------------------------
	 */

	/**
	 * One filter group: heading, checkbox list and the View More control.
	 *
	 * Rows past the visible count are marked .is-extra and hidden by CSS only
	 * when JavaScript runs, so without JavaScript every option stays usable.
	 * Hiding is per complete row (never by height), so a label that wraps to
	 * two or three lines is always fully visible or fully hidden.
	 *
	 * @param array<string, mixed> $args Group arguments.
	 * @return string
	 */
	public static function group( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'taxonomy'  => '',
				'name'      => '',
				'label'     => '',
				'selected'  => array(),
				'available' => null,
				'counts'    => array(),
				'id'        => '',
				'key'       => '',
				'direction' => 'asc',
				'single'    => false,
				'expanded'  => false,
			)
		);

		$taxonomy = (string) $args['taxonomy'];
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
			)
		);
		if ( is_wp_error( $terms ) || ! $terms ) {
			return '';
		}

		$selected  = array_map( 'strval', (array) $args['selected'] );
		$available = is_array( $args['available'] ) ? array_map( 'intval', $args['available'] ) : null;
		$counts    = (array) $args['counts'];
		$shown     = array();
		foreach ( self::sort_terms( $terms, $args['direction'] ) as $term ) {
			$is_selected = in_array( $term->slug, $selected, true );
			if ( null !== $available && ! in_array( (int) $term->term_id, $available, true ) && ! $is_selected ) {
				continue;
			}
			$shown[] = $term;
		}
		if ( ! $shown ) {
			return '';
		}

		$limit      = self::visible_count();
		$total      = count( $shown );
		$extra      = $limit > 0 ? max( 0, $total - $limit ) : 0;
		$group_id   = sanitize_html_class( (string) $args['id'] );
		$list_id    = $group_id . '-list';
		$label_id   = $group_id . '-label';
		$sel_count  = 0;
		$hidden_sel = 0;
		$rows       = '';

		foreach ( $shown as $index => $term ) {
			$is_selected = in_array( $term->slug, $selected, true );
			$is_extra    = $extra > 0 && $index >= $limit;
			if ( $is_selected ) {
				++$sel_count;
				if ( $is_extra ) {
					++$hidden_sel;
				}
			}
			$count   = (int) ( $counts[ $taxonomy ][ (int) $term->term_id ] ?? 0 );
			$classes = 'catazilo-check' . ( $is_extra ? ' is-extra' : '' ) . ( $is_selected ? ' is-selected' : '' );
			$rows   .= '<label class="' . esc_attr( $classes ) . '">'
				. '<input type="checkbox" name="' . esc_attr( (string) $args['name'] ) . '" value="' . esc_attr( $term->slug ) . '"' . checked( $is_selected, true, false ) . ' />'
				. '<span class="catazilo-check-name">' . esc_html( $term->name ) . '</span>'
				/* translators: %d: number of products. */
				. '<span class="catazilo-filter-count" aria-label="' . esc_attr( sprintf( _n( '%d product', '%d products', $count, 'catazilo' ), $count ) ) . '">(' . esc_html( number_format_i18n( $count ) ) . ')</span>'
				. '</label>';
		}

		$expanded = $extra > 0 && ! empty( $args['expanded'] );
		$html     = '<div class="catazilo-field catazilo-filter-group' . ( $sel_count ? ' has-selected' : '' ) . ( $expanded ? ' is-expanded' : '' ) . '" data-group="' . esc_attr( (string) $args['key'] ) . '" data-extra="' . esc_attr( (string) $extra ) . '"' . ( $args['single'] ? ' data-single="1"' : '' ) . '>';
		$html .= '<div class="catazilo-filter-head"><span class="catazilo-filter-label" id="' . esc_attr( $label_id ) . '">' . esc_html( (string) $args['label'] ) . '</span>';
		if ( $sel_count ) {
			/* translators: %d: number of selected options in this group. */
			$html .= '<span class="catazilo-filter-selected">' . esc_html( sprintf( _n( '%d selected', '%d selected', $sel_count, 'catazilo' ), $sel_count ) ) . '</span>';
		}
		$html .= '</div>';
		$html .= '<div class="catazilo-checks" id="' . esc_attr( $list_id ) . '" role="group" aria-labelledby="' . esc_attr( $label_id ) . '">' . $rows . '</div>';

		if ( $extra > 0 ) {
			/* translators: %d: number of additional options. */
			$more = sprintf( __( 'View More (%d)', 'catazilo' ), $extra );
			$less = __( 'View Less', 'catazilo' );
			$note = '';
			if ( $hidden_sel ) {
				/* translators: %d: number of selected options that are currently hidden. */
				$note = sprintf( _n( '%d selected filter hidden', '%d selected filters hidden', $hidden_sel, 'catazilo' ), $hidden_sel );
			}
			$html .= '<button type="button" class="catazilo-view-more" aria-expanded="' . ( $expanded ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $list_id ) . '" data-more="' . esc_attr( $more ) . '" data-less="' . esc_attr( $less ) . '">'
				. '<span class="catazilo-view-more-text">' . esc_html( $expanded ? $less : $more ) . '</span>'
				. wp_kses( '<svg class="catazilo-view-more-icon" aria-hidden="true" focusable="false" viewBox="0 0 12 8" width="12" height="8"><path d="M1 1.5l5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>', catazilo_kses_allowed_svg() )
				. '</button>';
			/* translators: %d: number of selected filters that are hidden in a collapsed list. */
			$html .= '<p class="catazilo-hidden-selected"' . ( $hidden_sel && ! $expanded ? '' : ' hidden' ) . ' data-template-one="' . esc_attr( _n( '%d selected filter hidden', '%d selected filters hidden', 1, 'catazilo' ) ) . '" data-template-many="' . esc_attr( _n( '%d selected filter hidden', '%d selected filters hidden', 2, 'catazilo' ) ) . '">' . esc_html( $note ) . '</p>';
		}

		$html .= '</div>';
		return wp_kses( $html, catazilo_kses_allowed_html( 'filter' ) );
	}

	/**
	 * Complete sidebar form: sticky search, filter groups and Clear filters.
	 *
	 * @param array<string, mixed> $ctx Rendering context.
	 * @return string
	 */
	public static function sidebar_form( $ctx ) {
		$ctx = wp_parse_args(
			$ctx,
			array(
				'action'           => '',
				'filters'          => catazilo_current_filters(),
				'counts'           => array(),
				'available'        => null,
				'collection_slugs' => null,
				'hidden'           => array(),
				'locked'           => array(),
				'instance'         => 'catazilo',
				'reset_url'        => '',
				'direction'        => '',
				'show_search'      => true,
				'show_groups'      => true,
			)
		);

		$filters   = $ctx['filters'];
		$available = $ctx['available'];
		$locked    = (array) $ctx['locked'];
		$direction = self::sort_direction( (string) $ctx['direction'] );
		$prefix    = sanitize_html_class( (string) $ctx['instance'] );
		$avail_for = static function ( $taxonomy ) use ( $available ) {
			return is_array( $available ) ? ( $available[ $taxonomy ] ?? array() ) : null;
		};
		$collection_slugs = is_array( $ctx['collection_slugs'] ) ? $ctx['collection_slugs'] : $filters['cz_category'];

		$groups       = '';
		$settings     = catazilo_get_settings();
		$expand_first = 'first' === ( $settings['filter_initial_group'] ?? 'none' );
		$add          = static function ( $html ) use ( &$groups, &$expand_first ) {
			if ( $expand_first && false !== strpos( $html, 'is-expanded' ) ) {
				$expand_first = false;
			}
			$groups .= $html;
		};
		if ( ! in_array( catazilo_taxonomy( 'brand' ), $locked, true ) ) {
			$add( self::group(
				array(
					'taxonomy'  => catazilo_taxonomy( 'brand' ),
					'name'      => 'cz_brand[]',
					'label'     => self::heading( catazilo_catalog_label( 'vendor' ) ),
					'selected'  => $filters['cz_brand'],
					'available' => $avail_for( catazilo_taxonomy( 'brand' ) ),
					'counts'    => $ctx['counts'],
					'id'        => $prefix . '-fg-vendor',
					'key'       => 'vendor',
					'direction' => $direction,
					'expanded'  => $expand_first,
				)
			) );
		}
		if ( ! in_array( catazilo_taxonomy( 'category' ), $locked, true ) ) {
			$add( self::group(
				array(
					'taxonomy'  => catazilo_taxonomy( 'category' ),
					'name'      => 'cz_category[]',
					'label'     => self::heading( catazilo_catalog_label( 'collection' ) ),
					'selected'  => $collection_slugs,
					'available' => $avail_for( catazilo_taxonomy( 'category' ) ),
					'counts'    => $ctx['counts'],
					'id'        => $prefix . '-fg-collection',
					'key'       => 'collection',
					'direction' => $direction,
					'single'    => true,
					'expanded'  => $expand_first,
				)
			) );
		}
		if ( ! in_array( catazilo_taxonomy( 'tag' ), $locked, true ) ) {
			$add( self::group(
				array(
					'taxonomy'  => catazilo_taxonomy( 'tag' ),
					'name'      => 'cz_tag[]',
					'label'     => self::heading( __( 'Tags', 'catazilo' ) ),
					'selected'  => $filters['cz_tag'],
					'available' => $avail_for( catazilo_taxonomy( 'tag' ) ),
					'counts'    => $ctx['counts'],
					'id'        => $prefix . '-fg-tag',
					'key'       => 'tag',
					'direction' => $direction,
					'expanded'  => $expand_first,
				)
			) );
		}
		foreach ( Attribute_Registry::all() as $attribute ) {
			if ( empty( $attribute['filterable'] ) ) {
				continue;
			}
			$taxonomy = Attribute_Registry::taxonomy( $attribute['slug'] );
			if ( in_array( $taxonomy, $locked, true ) ) {
				continue;
			}
			$add( self::group(
				array(
					'taxonomy'  => $taxonomy,
					'name'      => 'cz_attr[' . $attribute['slug'] . '][]',
					'label'     => self::heading( $attribute['name'], (string) ( $attribute['filter_label'] ?? '' ) ),
					'selected'  => $filters['cz_attr'][ $attribute['slug'] ] ?? array(),
					'available' => $avail_for( $taxonomy ),
					'counts'    => $ctx['counts'],
					'id'        => $prefix . '-fg-attr-' . $attribute['slug'],
					'key'       => 'attr-' . $attribute['slug'],
					'direction' => $direction,
					'expanded'  => $expand_first,
				)
			) );
		}

		ob_start();
		?>
		<form class="catazilo-sidebar-form catazilo-toolbar" method="get" action="<?php echo esc_url( (string) $ctx['action'] ); ?>">
			<?php foreach ( (array) $ctx['hidden'] as $hidden_name => $hidden_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( (string) $hidden_name ); ?>" value="<?php echo esc_attr( (string) $hidden_value ); ?>" />
			<?php endforeach; ?>
			<?php if ( $ctx['show_search'] ) : ?>
				<div class="catazilo-filter-search">
					<label class="catazilo-field">
						<span class="catazilo-sr-only"><?php esc_html_e( 'Search products', 'catazilo' ); ?></span>
						<input type="search" name="cz_q" value="<?php echo esc_attr( (string) $filters['cz_q'] ); ?>" placeholder="<?php esc_attr_e( 'Search products', 'catazilo' ); ?>" autocomplete="off" />
					</label>
				</div>
			<?php endif; ?>
			<div class="catazilo-toolbar-row">
				<?php echo wp_kses( $groups, catazilo_kses_allowed_html( 'filter' ) ); ?>
				<?php if ( '' === $groups && $ctx['show_groups'] ) : ?>
					<p class="catazilo-filters-empty"><?php esc_html_e( 'No filters are available for these products.', 'catazilo' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="catazilo-toolbar-actions">
				<button class="catazilo-reset" type="button" data-reset-url="<?php echo esc_url( (string) $ctx['reset_url'] ); ?>"><?php esc_html_e( 'Clear filters', 'catazilo' ); ?></button>
			</div>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Mobile drawer toggle button markup.
	 *
	 * @param string $controls ID of the sidebar.
	 * @return string
	 */
	public static function mobile_toggle( $controls ) {
		$html = '<button class="catazilo-mobile-filter-toggle" type="button" aria-expanded="false" aria-controls="' . esc_attr( $controls ) . '">'
			. wp_kses( '<svg aria-hidden="true" focusable="false" viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 5h14M5.5 10h9M8 15h4" stroke-linecap="round"/></svg>', catazilo_kses_allowed_svg() )
			. ' ' . esc_html__( 'Filters', 'catazilo' ) . '</button>'
			. '<div class="catazilo-mobile-filter-backdrop" aria-hidden="true"></div>';
		return wp_kses( $html, catazilo_kses_allowed_html( 'filter' ) );
	}

	/**
	 * Mobile drawer header markup.
	 *
	 * @return string
	 */
	public static function drawer_head() {
		return wp_kses(
			'<div class="catazilo-mobile-filter-head"><strong>' . esc_html__( 'Filter Products', 'catazilo' ) . '</strong><button class="catazilo-mobile-filter-close" type="button" aria-label="' . esc_attr__( 'Close filters', 'catazilo' ) . '">&times;</button></div>',
			catazilo_kses_allowed_html( 'filter' )
		);
	}
}
