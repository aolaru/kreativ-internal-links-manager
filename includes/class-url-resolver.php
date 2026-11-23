<?php
/**
 * Bounded, site-local URL resolution.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Bounded, site-local URL resolution.
 */
class URL_Resolver {
	/**
	 * Request-local resolution cache.
	 *
	 * @var array
	 */
	private $cache = array();
	/**
	 * Uncached resolution count.
	 *
	 * @var int
	 */
	private $lookups = 0;
	/**
	 * Maximum uncached URL resolutions.
	 *
	 * @var int
	 */
	private $limit;
	/**
	 * Whether report exclusions apply.
	 *
	 * @var bool
	 */
	private $apply_exclusions;

	/**
	 * Set the per-batch lookup budget and exclusion policy.
	 *
	 * @param int  $limit Maximum number of lookups or returned rows.
	 * @param bool $apply_exclusions Whether report URL exclusions apply.
	 */
	public function __construct( $limit = 1000, $apply_exclusions = true ) {
		$this->limit            = $limit;
		$this->apply_exclusions = $apply_exclusions;
	}

	/**
	 * Resolve a stored href within the configured home URL boundary.
	 *
	 * @param string $url Stored href value.
	 * @param int    $source_id Source post ID.
	 * @return int
	 * @throws \RuntimeException When the bounded URL lookup budget is exhausted.
	 */
	public function resolve( $url, $source_id = 0 ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $url || preg_match( '/[\x00-\x20\\\\]/', $url ) ) {
			return 0;
		}
		foreach ( $this->apply_exclusions ? Settings::get()['excluded_urls'] : array() as $pattern ) {
			if ( false !== strpos( $url, $pattern ) ) {
				return 0;
			}
		}
		if ( '#' === $url[0] ) {
			return $source_id && 'publish' === get_post_status( $source_id ) ? (int) $source_id : 0;
		}
		$home = wp_parse_url( home_url( '/' ) );
		$base = wp_parse_url( $source_id ? get_permalink( $source_id ) : home_url( '/' ) );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = $home['scheme'] . ':' . $url;
		}
		$parts = wp_parse_url( $url );
		if ( false === $parts ) {
			return 0;
		}
		if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return 0;
		}
		if ( isset( $parts['scheme'] ) && ! isset( $parts['host'] ) ) {
			return 0;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return 0;
		}
		if ( isset( $parts['host'] ) && strtolower( $home['host'] ) !== strtolower( $parts['host'] ) ) {
			return 0;
		}
		if ( isset( $parts['host'] ) ) {
			$home_default  = 'https' === $home['scheme'] ? 443 : 80;
			$url_default   = 'https' === ( $parts['scheme'] ?? $home['scheme'] ) ? 443 : 80;
			$expected_port = isset( $home['port'] ) && (int) $home['port'] !== $home_default ? (int) $home['port'] : $url_default;
			if ( (int) ( $parts['port'] ?? $url_default ) !== $expected_port ) {
				return 0;
			}
		}
		$path = $parts['path'] ?? '';
		if ( '' === $path ) {
			$path = $base['path'] ?? '/';
		}
		if ( '/' !== $path[0] ) {
			$base_path = $base['path'] ?? '/';
			$path      = substr( $base_path, 0, strrpos( $base_path, '/' ) + 1 ) . $path;
		}
		// Encoded separators can denote distinct resources; do not collapse them.
		if ( preg_match( '/%(?:2f|5c|00)/i', $path ) ) {
			return 0;
		}
		if ( false !== strpos( $path, '//' ) ) {
			return 0;
		}
		$segments = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '..' === rawurldecode( $segment ) ) {
				array_pop( $segments );
			} elseif ( '.' !== rawurldecode( $segment ) && '' !== $segment ) {
				$segments[] = $segment;
			}
		}
		$path      = '/' . implode( '/', $segments ) . ( $segments && '/' === substr( $path, -1 ) ? '/' : '' );
		$home_path = rtrim( $home['path'] ?? '', '/' );
		if ( $home_path && $path !== $home_path && 0 !== strpos( $path, $home_path . '/' ) ) {
			return 0;
		}
		$canonical = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path;
		if ( isset( $parts['query'] ) ) {
			$canonical .= '?' . $parts['query'];
		}
		if ( array_key_exists( $canonical, $this->cache ) ) {
			return $this->cache[ $canonical ];
		}
		if ( ++$this->lookups > $this->limit ) {
			throw new \RuntimeException( esc_html__( 'This batch exceeded its URL lookup limit. Reduce the batch size or review the link-heavy post.', 'kreativ-link-audit-suggestions' ) );
		}
		$id = url_to_postid( $canonical );
		if ( ! $id && false !== strpos( $path, '%' ) ) {
			$id = url_to_postid( str_replace( $path, rawurldecode( $path ), $canonical ) );
		}
		if ( $id && 'publish' !== get_post_status( $id ) ) {
			$id = 0;
		}
		$this->cache[ $canonical ] = (int) $id;
		return (int) $id;
	}
}
