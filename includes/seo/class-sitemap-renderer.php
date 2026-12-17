<?php
/**
 * Standalone Catazilo sitemap XML (Yoast / WordPress native / no SEO plugin).
 *
 * When Rank Math’s sitemap module is active, Rank Math renders the XML (and its
 * own stylesheet) via Catazilo providers — this class is not used then.
 *
 * Stylesheet policy:
 * - Yoast → reuse Yoast’s stylesheet processing instruction (discovered live).
 * - WordPress native → reuse core stylesheet URL when the filter still supplies one.
 * - Otherwise → Catazilo lightweight fallback XSL (not copied from SEO plugins).
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build and emit standards-compliant sitemap documents.
 */
class Sitemap_Renderer {
	/**
	 * Query var / rewrite slug for the Catazilo fallback stylesheet.
	 */
	const FALLBACK_XSL_SLUG = 'catazilo-sitemap';

	/**
	 * Emit a urlset for one Catazilo sitemap page.
	 *
	 * @param string $name Sitemap type key (Sitemap_Manager::PRODUCTS …).
	 * @param int    $page Page number (1-based).
	 * @return void
	 */
	public static function render( $name, $page = 1 ) {
		$map = Sitemap_Manager::map();
		if ( ! isset( $map[ $name ] ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}

		$entry = $map[ $name ];
		$page  = max( 1, (int) $page );
		$urls  = 'post' === $entry['kind']
			? self::product_urls( $page )
			: self::term_urls( (string) $entry['type'], $page );

		self::send_headers();
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$stylesheet = self::stylesheet_processing_instruction( $name );
		if ( '' !== $stylesheet ) {
			echo $stylesheet . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		foreach ( $urls as $row ) {
			echo "\t<url>\n\t\t<loc>" . esc_xml( $row['loc'] ) . "</loc>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( ! empty( $row['lastmod'] ) ) {
				echo "\t\t<lastmod>" . esc_xml( $row['lastmod'] ) . "</lastmod>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo "\t</url>\n";
		}
		echo '</urlset>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Emit the Catazilo fallback XSL (used when no SEO plugin stylesheet is available).
	 *
	 * @return void
	 */
	public static function render_fallback_xsl() {
		status_header( 200 );
		header( 'Content-Type: application/xslt+xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		header( 'Cache-Control: public, max-age=' . YEAR_IN_SECONDS );
		nocache_headers();

		$title = sprintf(
			/* translators: %s: site name. */
			__( 'XML Sitemap — %s', 'catazilo' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
<xsl:stylesheet version="1.0"
	xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
	xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
	exclude-result-prefixes="sitemap">
	<xsl:output method="html" version="1.0" encoding="UTF-8" indent="yes" doctype-system="about:legacy-compat"/>
	<xsl:template match="/">
		<html lang="en">
			<head>
				<meta charset="UTF-8"/>
				<title><?php echo esc_html( $title ); ?></title>
				<meta name="robots" content="noindex,follow"/>
				<style type="text/css">
					body{margin:0;padding:2rem;font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#1c1917;background:#fafaf9}
					h1{margin:0 0 1.25rem;font-size:1.5rem;font-weight:650}
					table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e7e5e4;border-radius:8px;overflow:hidden}
					th,td{padding:.65rem .85rem;text-align:left;border-bottom:1px solid #e7e5e4;vertical-align:top}
					th{font-size:.75rem;letter-spacing:.04em;text-transform:uppercase;color:#78716c;background:#f5f5f4}
					tr:last-child td{border-bottom:0}
					a{color:#0f766e;text-decoration:none}a:hover{text-decoration:underline}
					.meta{margin-top:1rem;font-size:.85rem;color:#78716c}
					.empty{color:#57534e}
				</style>
			</head>
			<body>
				<h1><?php echo esc_html( $title ); ?></h1>
				<xsl:choose>
					<xsl:when test="sitemap:urlset/sitemap:url">
						<table>
							<thead><tr><th>#</th><th>URL</th><th>Last Modified</th></tr></thead>
							<tbody>
								<xsl:for-each select="sitemap:urlset/sitemap:url">
									<tr>
										<td><xsl:value-of select="position()"/></td>
										<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
										<td><xsl:value-of select="sitemap:lastmod"/></td>
									</tr>
								</xsl:for-each>
							</tbody>
						</table>
						<p class="meta"><xsl:value-of select="count(sitemap:urlset/sitemap:url)"/> URLs</p>
					</xsl:when>
					<xsl:when test="sitemap:sitemapindex/sitemap:sitemap">
						<table>
							<thead><tr><th>#</th><th>Sitemap</th><th>Last Modified</th></tr></thead>
							<tbody>
								<xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap">
									<tr>
										<td><xsl:value-of select="position()"/></td>
										<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
										<td><xsl:value-of select="sitemap:lastmod"/></td>
									</tr>
								</xsl:for-each>
							</tbody>
						</table>
						<p class="meta"><xsl:value-of select="count(sitemap:sitemapindex/sitemap:sitemap)"/> sitemaps</p>
					</xsl:when>
					<xsl:otherwise>
						<p class="empty"><?php echo esc_html__( 'This sitemap has no entries yet.', 'catazilo' ); ?></p>
					</xsl:otherwise>
				</xsl:choose>
			</body>
		</html>
	</xsl:template>
</xsl:stylesheet>
		<?php
		exit;
	}

	/**
	 * xml-stylesheet processing instruction for the active SEO environment.
	 *
	 * Never hardcodes Rank Math / Yoast asset URLs. Discovers them through the
	 * provider’s own APIs/classes when available; otherwise uses the Catazilo fallback.
	 *
	 * @param string $sitemap_type Internal sitemap type (for Rank Math filters).
	 * @return string Full PI or empty string.
	 */
	public static function stylesheet_processing_instruction( $sitemap_type = '' ) {
		$provider = Sitemap_Manager::active_provider();

		if ( 'rank-math' === $provider ) {
			$pi = self::rank_math_stylesheet_pi( $sitemap_type );
			if ( '' !== $pi ) {
				return $pi;
			}
		}

		if ( 'yoast' === $provider ) {
			$pi = self::yoast_stylesheet_pi();
			if ( '' !== $pi ) {
				return $pi;
			}
		}

		if ( 'wordpress' === $provider ) {
			$pi = self::wordpress_stylesheet_pi();
			if ( '' !== $pi ) {
				return $pi;
			}
		}

		return self::fallback_stylesheet_pi();
	}

	/**
	 * Absolute URL of the Catazilo fallback XSL.
	 *
	 * @return string
	 */
	public static function fallback_stylesheet_url() {
		global $wp_rewrite;
		if ( $wp_rewrite instanceof \WP_Rewrite && $wp_rewrite->using_permalinks() ) {
			return home_url( '/' . self::FALLBACK_XSL_SLUG . '.xsl' );
		}
		return add_query_arg( 'catazilo_sitemap_xsl', '1', home_url( '/' ) );
	}

	/**
	 * @return string
	 */
	private static function fallback_stylesheet_pi() {
		$href = self::fallback_stylesheet_url();
		// Protocol-relative keeps mixed-content browsers happy (same pattern SEO plugins use).
		$href = preg_replace( '#^https?:#i', '', $href );
		return '<?xml-stylesheet type="text/xsl" href="' . esc_attr( $href ) . '"?>';
	}

	/**
	 * Discover Rank Math’s stylesheet PI via Router + its per-type filter.
	 *
	 * @param string $sitemap_type Type key.
	 * @return string
	 */
	private static function rank_math_stylesheet_pi( $sitemap_type ) {
		if ( ! class_exists( '\RankMath\Sitemap\Router' ) || ! method_exists( '\RankMath\Sitemap\Router', 'get_base_url' ) ) {
			return '';
		}
		$href = preg_replace( '/(^https?:)/i', '', \RankMath\Sitemap\Router::get_base_url( 'main-sitemap.xsl' ) );
		if ( ! is_string( $href ) || '' === $href ) {
			return '';
		}
		$pi = '<?xml-stylesheet type="text/xsl" href="' . esc_attr( $href ) . '"?>';
		$type = $sitemap_type ? $sitemap_type : '1';
		/**
		 * Rank Math filter (same hook Rank Math’s Generator applies).
		 *
		 * @param string $pi Stylesheet processing instruction.
		 */
		$filtered = apply_filters( 'rank_math/sitemap/' . $type . '_stylesheet_url', $pi );
		return is_string( $filtered ) ? $filtered : $pi;
	}

	/**
	 * Discover Yoast’s stylesheet PI from WPSEO_Sitemaps_Renderer (no hardcoded paths).
	 *
	 * @return string
	 */
	private static function yoast_stylesheet_pi() {
		if ( ! class_exists( '\WPSEO_Sitemaps_Renderer' ) ) {
			return '';
		}
		try {
			$renderer = new \WPSEO_Sitemaps_Renderer();
			$ref      = new \ReflectionObject( $renderer );
			if ( ! $ref->hasProperty( 'stylesheet' ) ) {
				return '';
			}
			$prop = $ref->getProperty( 'stylesheet' );
			$prop->setAccessible( true );
			$pi = (string) $prop->getValue( $renderer );
			if ( '' === $pi ) {
				return '';
			}
			$filtered = apply_filters( 'wpseo_stylesheet_url', $pi );
			return is_string( $filtered ) ? $filtered : $pi;
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * WordPress core stylesheet URL when still provided by the environment.
	 *
	 * @return string
	 */
	private static function wordpress_stylesheet_pi() {
		$url = apply_filters( 'wp_sitemaps_stylesheet_url', '' );
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		$type = preg_match( '/\.css(\?|$)/i', $url ) ? 'text/css' : 'text/xsl';
		$href = preg_replace( '#^https?:#i', '', $url );
		return '<?xml-stylesheet type="' . esc_attr( $type ) . '" href="' . esc_attr( $href ) . '"?>';
	}

	/**
	 * Index entries for enabled Catazilo sitemaps (loc + lastmod).
	 *
	 * @return array<int, array{loc:string,lastmod:string}>
	 */
	public static function index_entries() {
		$entries = array();
		foreach ( Sitemap_Manager::map() as $name => $entry ) {
			$pages = self::page_count( $name, $entry );
			for ( $page = 1; $page <= $pages; $page++ ) {
				$entries[] = array(
					'loc'     => Sitemap_Manager::url( $name, $page ),
					'lastmod' => self::lastmod( $name, $entry ),
				);
			}
		}
		return $entries;
	}

	/**
	 * How many sitemap files a type needs.
	 *
	 * @param string               $name  Type key.
	 * @param array<string, mixed> $entry Map entry.
	 * @return int
	 */
	private static function page_count( $name, $entry ) {
		unset( $name );
		$count = 'post' === $entry['kind']
			? self::count_products()
			: self::count_terms( (string) $entry['type'] );
		return max( 1, (int) ceil( max( 1, $count ) / Sitemap_Manager::max_urls() ) );
	}

	/**
	 * @param string               $name  Type key.
	 * @param array<string, mixed> $entry Map entry.
	 * @return string
	 */
	private static function lastmod( $name, $entry ) {
		unset( $name );
		if ( 'post' === $entry['kind'] ) {
			$latest = get_posts(
				array(
					'post_type'              => catazilo_post_type(),
					'post_status'            => 'publish',
					'has_password'           => false,
					'posts_per_page'         => 1,
					'orderby'                => 'modified',
					'order'                  => 'DESC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			if ( $latest ) {
				return mysql2date( DATE_W3C, get_post_modified_time( 'Y-m-d H:i:s', true, $latest[0] ), false );
			}
		}
		return gmdate( DATE_W3C );
	}

	/**
	 * @return int
	 */
	private static function count_products() {
		$q = new \WP_Query(
			array(
				'post_type'              => catazilo_post_type(),
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private static function count_terms( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'fields'     => 'ids',
			)
		);
		return is_array( $terms ) ? count( $terms ) : 0;
	}

	/**
	 * @param int $page Page.
	 * @return array<int, array{loc:string,lastmod?:string}>
	 */
	private static function product_urls( $page ) {
		$limit  = Sitemap_Manager::max_urls();
		$offset = ( $page - 1 ) * $limit;
		$urls   = array();
		$seen   = array();

		if ( 1 === $page ) {
			$archive = get_post_type_archive_link( catazilo_post_type() );
			if ( $archive ) {
				$urls[]           = array( 'loc' => $archive );
				$seen[ $archive ] = true;
			}
		}

		$query = new \WP_Query(
			array(
				'post_type'              => catazilo_post_type(),
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $post ) {
			if ( ! self::is_indexable_post( $post ) ) {
				continue;
			}
			$loc = get_permalink( $post );
			if ( ! $loc || isset( $seen[ $loc ] ) ) {
				continue;
			}
			$seen[ $loc ] = true;
			$urls[]       = array(
				'loc'     => $loc,
				'lastmod' => mysql2date( DATE_W3C, $post->post_modified_gmt, false ),
			);
		}

		return $urls;
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @param int    $page     Page.
	 * @return array<int, array{loc:string,lastmod?:string}>
	 */
	private static function term_urls( $taxonomy, $page ) {
		$limit  = Sitemap_Manager::max_urls();
		$offset = ( $page - 1 ) * $limit;
		$terms  = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => $limit,
				'offset'     => $offset,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$urls = array();
		$seen = array();
		foreach ( $terms as $term ) {
			if ( ! self::is_indexable_term( $term ) ) {
				continue;
			}
			$loc = get_term_link( $term );
			if ( is_wp_error( $loc ) || isset( $seen[ $loc ] ) ) {
				continue;
			}
			$seen[ $loc ] = true;
			$urls[]       = array( 'loc' => $loc );
		}
		return $urls;
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_indexable_post( $post ) {
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		$robots = get_post_meta( $post->ID, 'rank_math_robots', true );
		if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
			return false;
		}
		$yoast = get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === (string) $yoast ) {
			return false;
		}
		return true;
	}

	/**
	 * @param \WP_Term $term Term.
	 * @return bool
	 */
	private static function is_indexable_term( $term ) {
		if ( ! $term instanceof \WP_Term ) {
			return false;
		}
		$robots = get_term_meta( $term->term_id, 'rank_math_robots', true );
		if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
			return false;
		}
		$yoast = get_term_meta( $term->term_id, 'wpseo_noindex', true );
		if ( 'noindex' === $yoast ) {
			return false;
		}
		return true;
	}

	/**
	 * @return void
	 */
	private static function send_headers() {
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		nocache_headers();
	}
}
