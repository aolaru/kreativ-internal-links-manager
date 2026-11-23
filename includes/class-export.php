<?php
/**
 * Authorized, paginated UTF-8 CSV streaming.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Authorized, paginated UTF-8 CSV streaming.
 */
class Export {
	/**
	 * Neutralize leading spreadsheet formula and control prefixes.
	 *
	 * @param mixed $value CSV cell content.
	 * @return string
	 */
	public static function safe_cell( $value ) {
		$value = (string) $value;
		if ( 1 !== preg_match( '//u', $value ) ) {
			return '';
		}
		if ( preg_match( '/^[\s\x00-\x20\x{FEFF}]*[=+\-@]/u', $value ) || preg_match( '/^[\t\r\n]/', $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Stream an authorized filtered report in bounded CSV chunks.
	 *
	 * @return void
	 */
	public static function download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'kreativ-link-audit-suggestions' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kreativ_ilm_export' );
		$kind = sanitize_key( wp_unslash( $_GET['report'] ?? '' ) );
		if ( ! in_array( $kind, array( 'orphaned', 'weak', 'explorer', 'suggestions', 'history' ), true ) ) {
			wp_die( esc_html__( 'Unknown report.', 'kreativ-link-audit-suggestions' ), '', array( 'response' => 400 ) );
		}
		$filters = Admin::filters();
		if ( in_array( $kind, array( 'orphaned', 'weak' ), true ) ) {
			$filters['kind'] = $kind;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="kreativ-internal-links-' . $kind . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$stream = fopen( 'php://output', 'w' );
		fwrite( $stream, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming the HTTP response, not writing a filesystem file.
		if ( 'history' === $kind ) {
			$columns = array( 'operation_id', 'created_at', 'user_id', 'source_id', 'source_title', 'target_id', 'target_title', 'anchor', 'status' );
		} elseif ( 'suggestions' === $kind ) {
			$columns = array( 'source_id', 'source_title', 'target_id', 'target_title', 'score', 'anchor', 'passage', 'reason', 'insertable' );
		} else {
			$columns = array( 'post_id', 'post_title', 'post_type', 'post_date', 'post_modified', 'incoming', 'outgoing', 'unique_targets', 'self_links', 'suggestions', 'analyzed_at' );
		}
		// Stable machine-readable column names are intentionally not translated.
		fputcsv( $stream, $columns, ',', '"', '' );
		$offset = 0;
		do {
			$data = in_array( $kind, array( 'history', 'suggestions' ), true ) ? Records::query( $kind, $filters, 250, $offset ) : Link_Index::report( $filters, 250, $offset );
			foreach ( $data['rows'] as $row ) {
				$cells = array();
				foreach ( $columns as $column ) {
					$cells[] = self::safe_cell( $row[ $column ] ?? '' );
				}
				fputcsv( $stream, $cells, ',', '"', '' );
			}
			$offset      += 250;
			$rows_written = count( $data['rows'] );
		} while ( 250 === $rows_written && ! connection_aborted() );
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the HTTP output stream.
		exit;
	}
}
