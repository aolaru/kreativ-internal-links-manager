<?php
/**
 * Explainable local relevance with indexed, bounded candidate generation.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Explainable local relevance with indexed, bounded candidate generation.
 */
class Suggestion_Engine {
	/**
	 * Extract significant Unicode words using the extensible stop-word list.
	 *
	 * @param mixed $text Internal method argument.
	 * @return array
	 */
	public static function words( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		preg_match_all( '/[\p{L}\p{N}]{3,}/u', $text, $matches );
		$stop = explode( ' ', 'the and for that this with from your you are was were have has had not but can will would should into about more most some any all our their they them its how what when where which who why does did also than then these those here there click read learn article page post best very such each only other just use using used been being through over under after before between without de la si sau cu din pe pentru este sunt care mai unul unei un the' );
		$stop = apply_filters( 'kreativ_ilm_stop_words', $stop );
		return array_values(
			array_filter(
				$matches[0],
				static function ( $word ) use ( $stop ) {
					return strlen( $word ) <= 100 && ! in_array( $word, $stop, true );
				}
			)
		);
	}

	/**
	 * Extract bounded title, keyword, category, and tag signals.
	 *
	 * @param WP_Post $post Stored published post.
	 * @return array
	 */
	public static function features( $post ) {
		$frequency = array_count_values( self::words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) );
		arsort( $frequency );
		return array(
			'title'    => array_slice( array_values( array_unique( self::words( html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) ), 0, 20 ),
			'keyword'  => array_slice( array_keys( $frequency ), 0, 40 ),
			'category' => array_map( 'strval', array_slice( wp_get_post_categories( $post->ID ), 0, 50 ) ),
			'tag'      => array_map( 'strval', array_slice( wp_get_post_tags( $post->ID, array( 'fields' => 'ids' ) ), 0, 50 ) ),
		);
	}

	/**
	 * Generate bounded candidate IDs from indexed term posting lists.
	 *
	 * @param int   $id WordPress post ID.
	 * @param array $features Bounded token groups for this source.
	 * @return array
	 */
	public static function candidates( $id, $features ) {
		global $wpdb;
		$table   = Link_Index::table( 'terms' );
		$queries = array();
		foreach ( $features as $kind => $tokens ) {
			foreach ( array_slice( $tokens, 0, 20 ) as $token ) {
				$alias  = 'c' . count( $queries );
				$weight = 'title' === $kind ? 3 : 1;
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
				$queries[] = $wpdb->prepare( "SELECT post_id,$weight AS weight FROM (SELECT post_id FROM $table WHERE kind=%s AND token=%s AND post_id<>%d ORDER BY post_id DESC LIMIT 120) $alias", $kind, $token, $id );
			}
		}
		if ( ! $queries ) {
			return array();
		}
		// Every token has a hard posting-list cap before aggregation, even for broad categories.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		return array_map( 'intval', $wpdb->get_col( 'SELECT post_id,SUM(weight) AS relevance FROM (' . implode( ' UNION ALL ', $queries ) . ') candidates GROUP BY post_id ORDER BY relevance DESC,post_id DESC LIMIT 120' ) );
	}

	/**
	 * Load candidate features in one query with live visibility checks.
	 *
	 * @param array $ids Candidate post IDs.
	 * @return array
	 */
	private static function indexed_features( $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$table = Link_Index::table( 'terms' );
		$docs  = Link_Index::table( 'documents' );
		$ids   = implode( ',', array_map( 'absint', $ids ) );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$rows = $wpdb->get_results( "SELECT f.* FROM $table f INNER JOIN $docs d ON d.post_id=f.post_id INNER JOIN {$wpdb->posts} p ON p.ID=f.post_id WHERE f.post_id IN ($ids) AND " . Link_Index::visibility_sql(), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $out[ $row['post_id'] ] ) ) {
				$out[ $row['post_id'] ] = array(
					'title'    => array(),
					'keyword'  => array(),
					'category' => array(),
					'tag'      => array(),
				);
			}
			$out[ $row['post_id'] ][ $row['kind'] ][] = $row['token'];
		}
		return $out;
	}

	/**
	 * Compute weighted Dice overlap with a meaningful-signal gate.
	 *
	 * @param array $a Source feature sets.
	 * @param array $b Destination feature sets.
	 * @return array
	 */
	public static function score( $a, $b ) {
		$score  = 0;
		$labels = array();
		$names  = array(
			'title'    => __( 'Matching title keywords', 'kreativ-link-audit-suggestions' ),
			'category' => __( 'Shared category', 'kreativ-link-audit-suggestions' ),
			'tag'      => __( 'Shared tags', 'kreativ-link-audit-suggestions' ),
			'keyword'  => __( 'Matching content keywords', 'kreativ-link-audit-suggestions' ),
		);
		$hits   = array();
		foreach ( array(
			'title'    => 35,
			'category' => 25,
			'tag'      => 15,
			'keyword'  => 25,
		) as $kind => $weight ) {
			$common        = count( array_intersect( $a[ $kind ], $b[ $kind ] ) );
			$hits[ $kind ] = $common;
			$denominator   = count( $a[ $kind ] ) + count( $b[ $kind ] );
			$part          = $denominator ? $weight * 2 * $common / $denominator : 0;
			$score        += $part;
			if ( $common ) {
				$labels[] = $names[ $kind ] . ' (' . round( $part, 1 ) . '/' . $weight . ')';
			}
		}
		if ( $hits['title'] < 2 && ( $hits['keyword'] < 3 || ! ( $hits['category'] || $hits['tag'] ) ) ) {
			$score = 0;
		}
		return array(
			'score'  => round( $score, 2 ),
			'reason' => implode( '; ', $labels ),
		);
	}

	/**
	 * Find a unique existing title phrase or return a manual-review suggestion.
	 *
	 * @param mixed $source Source post or ID, as required by the caller.
	 * @param mixed $target Destination post or ID, as required by the caller.
	 * @return array
	 */
	private static function anchor( $source, $target ) {
		$title      = html_entity_decode( wp_strip_all_tags( $target->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$phrases    = array( $title );
		$words      = preg_split( '/\s+/u', trim( $title ) );
		$word_count = count( $words );
		for ( $length = min( 6, count( $words ) ); $length >= 2; --$length ) {
			for ( $i = 0; $i <= $word_count - $length; ++$i ) {
				$phrases[] = implode( ' ', array_slice( $words, $i, $length ) );
			}
		}
		foreach ( array_slice( array_unique( $phrases ), 0, 60 ) as $phrase ) {
			$location = Content_Parser::locate( $source, $phrase );
			if ( ! is_wp_error( $location ) ) {
				return array(
					'anchor'     => $location['text'],
					'passage'    => $location['passage'],
					'insertable' => 1,
				);
			}
		}
		$reason = Content_Parser::locations( $source );
		return array(
			'anchor'     => wp_html_excerpt( $title, 180, '' ),
			'passage'    => is_wp_error( $reason ) ? $reason->get_error_message() : __( 'No unique matching plain-text phrase. Review and edit the source manually.', 'kreativ-link-audit-suggestions' ),
			'insertable' => 0,
		);
	}

	/**
	 * Replace one source’s explainable ranked suggestion cache.
	 *
	 * @param int $id WordPress post ID.
	 * @return void
	 */
	public static function generate( $id ) {
		global $wpdb;
		$table  = Link_Index::table( 'suggestions' );
		$source = get_post( $id );
		$wpdb->delete( $table, array( 'source_id' => $id ), array( '%d' ) );
		if ( ! Link_Index::eligible( $source ) ) {
			return;
		}
		$features = self::features( $source );
		$settings = Settings::get();
		$results  = array();
		$links    = Link_Index::table( 'links' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$existing = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT target_id FROM $links WHERE source_id=%d", $id ) ) );
		// URL exclusions affect reports, never the rule against suggesting an existing destination.
		if ( $settings['excluded_urls'] ) {
			$resolver = new URL_Resolver( 1000, false );
			foreach ( Content_Parser::links( $source->post_content ) as $link ) {
				$existing[] = $resolver->resolve( $link['url'], $id );
			}
		}
		foreach ( self::indexed_features( self::candidates( $id, $features ) ) as $target_id => $target_features ) {
			$target_id = (int) $target_id;
			if ( in_array( $target_id, $existing, true ) ) {
				continue;
			}
			$result = self::score( $features, $target_features );
			if ( $result['score'] >= $settings['min_score'] ) {
				$results[] = array_merge( $result, array( 'target_id' => $target_id ) );
			}
		}
		usort(
			$results,
			static function ( $a, $b ) {
				$difference = $b['score'] <=> $a['score'];
				return $difference ? $difference : $a['target_id'] <=> $b['target_id'];
			}
		);
		$anchors = array();
		foreach ( array_slice( $results, 0, $settings['max_suggestions'] ) as $result ) {
			$anchor     = self::anchor( $source, get_post( $result['target_id'] ) );
			$normalized = strtolower( $anchor['anchor'] );
			if ( in_array( $normalized, $anchors, true ) ) {
				continue;
			}
			$anchors[] = $normalized;
			Link_Index::checked(
				$wpdb->insert(
					$table,
					array_merge(
						$result,
						$anchor,
						array(
							'source_id'    => $id,
							'content_hash' => hash( 'sha256', $source->post_content ),
						)
					)
				)
			);
		}
	}
}
