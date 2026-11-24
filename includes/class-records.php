<?php
/**
 * Paginated suggestions and history queries shared by admin and exports.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Paginated suggestions and history queries shared by admin and exports.
 */
class Records {
	/**
	 * Read paginated suggestions or history with live visibility filtering.
	 *
	 * @param string $kind Allowlisted report kind.
	 * @param array  $filters Sanitized, read-only report filters.
	 * @param int    $limit Maximum number of lookups or returned rows.
	 * @param int    $offset Zero-based report row offset.
	 * @return array
	 */
	public static function query( $kind, $filters = array(), $limit = 20, $offset = 0 ) {
		global $wpdb;
		$table = Link_Index::table( 'history' === $kind ? 'history' : 'suggestions' );
		$where = Link_Index::visibility_sql( 's' ) . ' AND ' . Link_Index::visibility_sql( 't' );
		if ( 'suggestions' === $kind && '1' === ( $filters['quick'] ?? '' ) ) {
			$where .= ' AND r.insertable=1 AND r.score>=90';
		}
		if ( ! empty( $filters['source'] ) ) {
			$where .= $wpdb->prepare( ' AND r.source_id=%d', $filters['source'] );
		}
		if ( ! empty( $filters['target'] ) ) {
			$where .= $wpdb->prepare( ' AND r.target_id=%d', $filters['target'] );
		}
		if ( ! empty( $filters['search'] ) ) {
			$where .= $wpdb->prepare( ' AND (s.post_title LIKE %s OR t.post_title LIKE %s)', '%' . $wpdb->esc_like( $filters['search'] ) . '%', '%' . $wpdb->esc_like( $filters['search'] ) . '%' );
		}
		$from  = "$table r INNER JOIN {$wpdb->posts} s ON s.ID=r.source_id INNER JOIN {$wpdb->posts} t ON t.ID=r.target_id";
		$order = 'history' === $kind ? 'r.created_at DESC,r.operation_id' : 'r.score DESC,r.source_id,r.target_id';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $from WHERE $where" );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.*,s.post_title AS source_title,t.post_title AS target_title FROM $from WHERE $where ORDER BY $order LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		return array(
			'rows'  => $rows,
			'total' => $count,
		);
	}
}
