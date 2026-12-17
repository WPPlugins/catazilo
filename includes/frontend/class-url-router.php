<?php
/**
 * Product archive and single product addresses.
 *
 * The archive slug (has_archive) and the single product slug (rewrite slug)
 * are separate settings. When either changes, the previous value is kept in a
 * short history so old links answer with one 301 to the current address.
 * Redirects run only for requests that would otherwise be a 404, so they can
 * never shadow a real page, post or term.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permalink history, redirects and conflict checks.
 */
final class Url_Router {
	const HISTORY_OPTION = 'catazilo_url_history';
	const HISTORY_LIMIT  = 10;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_addresses' ), 2 );
	}

	/**
	 * Previous slugs: array( 'archive' => string[], 'single' => string[] ).
	 *
	 * @return array<string, string[]>
	 */
	public static function history() {
		$history = get_option( self::HISTORY_OPTION, array() );
		$history = is_array( $history ) ? $history : array();
		$out     = array();
		foreach ( array( 'archive', 'single' ) as $kind ) {
			$out[ $kind ] = array_values( array_filter( array_map( 'sanitize_title', (array) ( $history[ $kind ] ?? array() ) ) ) );
		}
		return $out;
	}

	/**
	 * Remember slugs that are no longer used.
	 *
	 * @param array<string, string> $old Slugs by kind ('archive', 'single').
	 * @return void
	 */
	public static function remember( $old ) {
		$history = self::history();
		foreach ( array( 'archive', 'single' ) as $kind ) {
			$slug = sanitize_title( (string) ( $old[ $kind ] ?? '' ) );
			if ( '' === $slug ) {
				continue;
			}
			$list = array_values( array_diff( $history[ $kind ], array( $slug ) ) );
			array_unshift( $list, $slug );
			$history[ $kind ] = array_slice( $list, 0, self::HISTORY_LIMIT );
		}
		update_option( self::HISTORY_OPTION, $history, false );
	}

	/**
	 * Send requests for a previous archive or product address to the current one.
	 *
	 * @return void
	 */
	public static function redirect_old_addresses() {
		if ( ! is_404() || ! get_option( 'permalink_structure' ) ) {
			return;
		}
		$path = self::request_path();
		if ( '' === $path ) {
			return;
		}
		$target = self::target_for( $path );
		if ( '' === $target ) {
			return;
		}
		// Visitor query arguments (filters, tracking) travel with the redirect,
		// sanitized and re-encoded. The destination itself is always a
		// permalink of this site.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect of a public address.
		$args = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' );
		if ( is_array( $args ) && $args ) {
			$target = add_query_arg( urlencode_deep( $args ), $target );
		}
		$target = wp_validate_redirect( $target, '' );
		if ( '' === $target ) {
			return;
		}
		if ( trim( (string) wp_parse_url( $target, PHP_URL_PATH ), '/' ) === trim( catazilo_request_path(), '/' ) ) {
			return;
		}
		do_action( 'litespeed_control_set_nocache', 'Catazilo address redirect' );
		wp_safe_redirect( $target, 301, 'Catazilo' );
		exit;
	}

	/**
	 * Current address for an old path, or '' when the path is not an old address.
	 *
	 * @param string $path Request path relative to the site, without slashes at the ends.
	 * @return string
	 */
	public static function target_for( $path ) {
		$bases   = catazilo_public_bases();
		$history = self::history();

		$singles = array_diff( $history['single'], array( $bases['product'] ) );
		foreach ( $singles as $base ) {
			if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/([^/]+)$#', $path, $match ) ) {
				$post = get_page_by_path( sanitize_title( $match[1] ), OBJECT, catazilo_post_type() );
				if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
					return (string) get_permalink( $post );
				}
			}
		}

		// Old archive slugs, and the bare single product slug (/product/ has no
		// page of its own when the archive lives at another address).
		$archives = array_diff( array_merge( $history['archive'], array( $bases['product'] ) ), array( $bases['archive'] ) );
		foreach ( $archives as $base ) {
			if ( preg_match( '#^' . preg_quote( $base, '#' ) . '(?:/page/([0-9]+))?$#', $path, $match ) ) {
				$link = get_post_type_archive_link( catazilo_post_type() );
				if ( ! is_string( $link ) || '' === $link ) {
					return '';
				}
				$page = isset( $match[1] ) ? (int) $match[1] : 0;
				return $page > 1 ? user_trailingslashit( trailingslashit( $link ) . 'page/' . $page, 'paged' ) : $link;
			}
		}
		return '';
	}

	/**
	 * Other content that already answers at /{slug}/ (or below it).
	 *
	 * @param string $slug Candidate slug.
	 * @param string $kind 'archive' or 'single'.
	 * @return string[] Human-readable conflicts.
	 */
	public static function conflicts( $slug, $kind ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return array();
		}
		$own      = catazilo_post_type();
		$messages = array();

		$page = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $page instanceof \WP_Post && in_array( $page->post_status, array( 'publish', 'private' ), true ) ) {
			$messages[] = 'archive' === $kind
				/* translators: 1: page title, 2: address. */
				? sprintf( __( 'The page "%1$s" already uses %2$s. The product archive takes priority, so that page will not be reachable at this address.', 'catazilo' ), get_the_title( $page ), '/' . $slug . '/' )
				/* translators: 1: page title, 2: address. */
				: sprintf( __( 'The page "%1$s" already uses %2$s. Its child pages would be replaced by product pages at the same addresses.', 'catazilo' ), get_the_title( $page ), '/' . $slug . '/' );
		}

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( $own === $type->name || ! is_array( $type->rewrite ) ) {
				continue;
			}
			$type_slug = trim( (string) ( $type->rewrite['slug'] ?? '' ), '/' );
			$archive   = true === $type->has_archive ? $type_slug : ( is_string( $type->has_archive ) ? trim( $type->has_archive, '/' ) : '' );
			if ( $slug === $type_slug || $slug === $archive ) {
				/* translators: 1: content type name, 2: address. */
				$messages[] = sprintf( __( 'The content type "%1$s" already uses %2$s.', 'catazilo' ), $type->labels->name, '/' . $slug . '/' );
			}
		}

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( ! is_array( $taxonomy->rewrite ) ) {
				continue;
			}
			if ( trim( (string) ( $taxonomy->rewrite['slug'] ?? '' ), '/' ) === $slug ) {
				/* translators: 1: taxonomy name, 2: address. */
				$messages[] = sprintf( __( 'The taxonomy "%1$s" already uses %2$s.', 'catazilo' ), $taxonomy->labels->name, '/' . $slug . '/' );
			}
		}
		return $messages;
	}

	/**
	 * Request path relative to the site address.
	 *
	 * @return string
	 */
	private static function request_path() {
		$path = trim( catazilo_request_path(), '/' );
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home ) {
			if ( $path === $home ) {
				return '';
			}
			if ( 0 !== strpos( $path, $home . '/' ) ) {
				return '';
			}
			$path = substr( $path, strlen( $home ) + 1 );
		}
		return strtolower( rawurldecode( $path ) );
	}

}
