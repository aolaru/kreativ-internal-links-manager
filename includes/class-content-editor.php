<?php
/**
 * Preview-bound, reversible editorial changes.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Preview-bound, reversible editorial changes.
 */
class Content_Editor {
	/**
	 * Require site administration, source editing permission, and safe storage.
	 *
	 * @param mixed $source Source post or ID, as required by the caller.
	 * @param mixed $target Destination post or ID, as required by the caller.
	 * @return true|WP_Error
	 */
	private static function authorize( $source, $target = null ) {
		if ( ! current_user_can( 'manage_options' ) || ! $source || ! current_user_can( 'edit_post', $source->ID ) || ! Link_Index::eligible( $source ) || ( $target && ! Link_Index::eligible( $target ) ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot modify this published content.', 'kreativ-link-audit-suggestions' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		if ( wp_check_post_lock( $source->ID ) ) {
			return new \WP_Error( 'editor_lock', __( 'Another editor is working on this post. Try again later.', 'kreativ-link-audit-suggestions' ) );
		}
		if ( ! self::transactional_storage() ) {
			return new \WP_Error( 'storage', __( 'Automatic editing requires transactional storage for posts and history. Use the WordPress editor on this database.', 'kreativ-link-audit-suggestions' ) );
		}
		return true;
	}

	/**
	 * Require rollback support for source posts and operation history.
	 *
	 * @return bool
	 */
	private static function transactional_storage() {
		global $wpdb;
		if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
			return true;
		}
		foreach ( array( $wpdb->posts, Link_Index::table( 'history' ) ) as $table ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );
			if ( ! $row || 'innodb' !== strtolower( $row['Engine'] ?? '' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Create an expiring, user-bound preview without modifying content.
	 *
	 * @param int $source_id Source post ID.
	 * @param int $target_id Destination post ID.
	 * @return array|WP_Error
	 */
	public static function preview( $source_id, $target_id ) {
		global $wpdb;
		$source     = get_post( $source_id );
		$target     = get_post( $target_id );
		$permission = self::authorize( $source, $target );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! $target || $source_id === $target_id || Link_Index::has_link( $source_id, $target_id ) ) {
			return new \WP_Error( 'existing', __( 'This destination is already linked or unavailable.', 'kreativ-link-audit-suggestions' ) );
		}
		$table = Link_Index::table( 'suggestions' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$suggestion = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE source_id=%d AND target_id=%d", $source_id, $target_id ), ARRAY_A );
		if ( ! $suggestion || ! $suggestion['insertable'] || ! hash_equals( $suggestion['content_hash'], hash( 'sha256', $source->post_content ) ) ) {
			return new \WP_Error( 'stale', __( 'This suggestion needs to be refreshed before insertion.', 'kreativ-link-audit-suggestions' ) );
		}
		$location = Content_Parser::locate( $source, $suggestion['anchor'] );
		if ( is_wp_error( $location ) ) {
			return $location;
		}
		$operation = wp_generate_uuid4();
		$url       = get_permalink( $target_id );
		$html      = '<a href="' . esc_url( $url ) . '" data-kreativ-ilm="' . esc_attr( $operation ) . '">' . $location['text'] . '</a>';
		$preview   = array(
			'operation_id'  => $operation,
			'source_id'     => $source_id,
			'target_id'     => $target_id,
			'user_id'       => get_current_user_id(),
			'before_hash'   => hash( 'sha256', $source->post_content ),
			'offset'        => $location['offset'],
			'original_text' => $location['text'],
			'inserted_html' => $html,
			'url'           => $url,
		);
		set_transient( 'kreativ_ilm_preview_' . $operation, $preview, 15 * MINUTE_IN_SECONDS );
		$size  = strlen( $source->post_content );
		$start = max( 0, $location['offset'] - 180 );
		$end   = min( $size, $location['offset'] + strlen( $location['text'] ) + 180 );
		while ( $start < $location['offset'] && 0x80 === ( ord( $source->post_content[ $start ] ) & 0xC0 ) ) {
			++$start;
		}
		while ( $end < $size && 0x80 === ( ord( $source->post_content[ $end ] ) & 0xC0 ) ) {
			++$end;
		}
		return array(
			'operation_id' => $operation,
			'before'       => substr( $source->post_content, $start, $end - $start ),
			'after'        => substr( $source->post_content, $start, $location['offset'] - $start ) . $html . substr( $source->post_content, $location['offset'] + strlen( $location['text'] ), $end - $location['offset'] - strlen( $location['text'] ) ),
			'source_title' => get_the_title( $source ),
			'target_title' => get_the_title( $target ),
		);
	}

	/**
	 * Validate the preview and commit an idempotent content patch with history.
	 *
	 * @param string $operation UUID identifying the approved operation.
	 * @return array|WP_Error
	 * @throws \RuntimeException Internally on conflicts; caught and returned as WP_Error.
	 */
	public static function insert( $operation ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'forbidden', __( 'Administrator access is required.', 'kreativ-link-audit-suggestions' ) );
		}
		$table = Link_Index::table( 'history' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE operation_id=%s", $operation ), ARRAY_A );
		if ( $existing ) {
			if ( ! current_user_can( 'edit_post', $existing['source_id'] ) ) {
				return new \WP_Error( 'forbidden', __( 'You cannot edit this source.', 'kreativ-link-audit-suggestions' ) );
			}
			return 'inserted' === $existing['status'] ? array( 'message' => __( 'This link was already inserted.', 'kreativ-link-audit-suggestions' ) ) : new \WP_Error( 'operation', __( 'This operation has already been used. Create a new preview.', 'kreativ-link-audit-suggestions' ) );
		}
		$preview = get_transient( 'kreativ_ilm_preview_' . $operation );
		if ( ! $preview || get_current_user_id() !== $preview['user_id'] ) {
			return new \WP_Error( 'expired', __( 'The preview expired. Preview the suggestion again.', 'kreativ-link-audit-suggestions' ) );
		}
		$lock = new Lock( 'post_' . $preview['source_id'] );
		if ( ! $lock->acquire() ) {
			return new \WP_Error( 'busy', __( 'This post is being modified. Retry shortly.', 'kreativ-link-audit-suggestions' ) );
		}
		try {
			Link_Index::checked( $wpdb->query( 'START TRANSACTION' ) );
			// Lock the source row on transactional MySQL. The SQLite test driver translates this.
			Link_Index::checked( $wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $preview['source_id'] ) ) );
			clean_post_cache( $preview['source_id'] );
			$source     = get_post( $preview['source_id'] );
			$target     = get_post( $preview['target_id'] );
			$permission = self::authorize( $source, $target );
			if ( is_wp_error( $permission ) ) {
				throw new \RuntimeException( $permission->get_error_message() );
			}
			if ( ! $target || ! hash_equals( $preview['before_hash'], hash( 'sha256', $source->post_content ) ) || get_permalink( $target->ID ) !== $preview['url'] ) {
				throw new \RuntimeException( esc_html__( 'Content or destination changed after preview. Create a new preview.', 'kreativ-link-audit-suggestions' ) );
			}
			if ( Link_Index::has_link( $source->ID, $target->ID ) ) {
				throw new \RuntimeException( esc_html__( 'The destination is already linked.', 'kreativ-link-audit-suggestions' ) );
			}
			$location = Content_Parser::locate( $source, $preview['original_text'] );
			if ( is_wp_error( $location ) || $location['offset'] !== $preview['offset'] ) {
				throw new \RuntimeException( esc_html__( 'The content location is no longer safe.', 'kreativ-link-audit-suggestions' ) );
			}
			$after = substr_replace( $source->post_content, $preview['inserted_html'], $preview['offset'], strlen( $preview['original_text'] ) );
			Link_Index::checked(
				$wpdb->insert(
					$table,
					array(
						'operation_id'  => $operation,
						'source_id'     => $source->ID,
						'target_id'     => $target->ID,
						'user_id'       => get_current_user_id(),
						'anchor'        => $preview['original_text'],
						'status'        => 'pending',
						'before_hash'   => $preview['before_hash'],
						'after_hash'    => hash( 'sha256', $after ),
						'original_text' => $preview['original_text'],
						'inserted_html' => $preview['inserted_html'],
						'created_at'    => current_time( 'mysql', true ),
					)
				)
			);
			self::save_post( $source->ID, $after );
			Link_Index::checked( $wpdb->update( $table, array( 'status' => 'inserted' ), array( 'operation_id' => $operation ) ) );
			Link_Index::checked( $wpdb->query( 'COMMIT' ) );
			delete_transient( 'kreativ_ilm_preview_' . $operation );
			self::refresh( $source->ID );
			return array( 'message' => __( 'Link inserted. You can undo it in History.', 'kreativ-link-audit-suggestions' ) );
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			clean_post_cache( $preview['source_id'] );
			return new \WP_Error( 'conflict', $error->getMessage() );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Remove a uniquely identifiable plugin link while preserving other edits.
	 *
	 * @param string $operation UUID identifying the approved operation.
	 * @return array|WP_Error
	 * @throws \RuntimeException Internally on conflicts; caught and returned as WP_Error.
	 */
	public static function undo( $operation ) {
		global $wpdb;
		$table = Link_Index::table( 'history' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE operation_id=%s", $operation ), ARRAY_A );
		if ( ! $row ) {
			return new \WP_Error( 'missing', __( 'This change was not found.', 'kreativ-link-audit-suggestions' ) );
		}
		$permission = self::authorize( get_post( $row['source_id'] ) );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( 'undone' === $row['status'] ) {
			return array( 'message' => __( 'This change is already undone.', 'kreativ-link-audit-suggestions' ) );
		}
		if ( 'inserted' !== $row['status'] ) {
			return new \WP_Error( 'status', __( 'This change requires manual review.', 'kreativ-link-audit-suggestions' ) );
		}
		$lock = new Lock( 'post_' . $row['source_id'] );
		if ( ! $lock->acquire() ) {
			return new \WP_Error( 'busy', __( 'This post is being modified. Retry shortly.', 'kreativ-link-audit-suggestions' ) );
		}
		try {
			Link_Index::checked( $wpdb->query( 'START TRANSACTION' ) );
			Link_Index::checked( $wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $row['source_id'] ) ) );
			clean_post_cache( $row['source_id'] );
			$post  = get_post( $row['source_id'] );
			$valid = self::authorize( $post );
			if ( is_wp_error( $valid ) ) {
				throw new \RuntimeException( $valid->get_error_message() );
			}
			$after = self::undo_patch( $post, $row );
			if ( is_wp_error( $after ) ) {
				throw new \RuntimeException( $after->get_error_message() );
			}
			self::save_post( $post->ID, $after );
			Link_Index::checked( $wpdb->update( $table, array( 'status' => 'undone' ), array( 'operation_id' => $operation ) ) );
			Link_Index::checked( $wpdb->query( 'COMMIT' ) );
			self::refresh( $post->ID );
			return array( 'message' => __( 'Link removed. Later edits were preserved.', 'kreativ-link-audit-suggestions' ) );
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			clean_post_cache( $row['source_id'] );
			return new \WP_Error( 'conflict', $error->getMessage() );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Validate and calculate a reversible patch without writing it.
	 *
	 * @param WP_Post $post Stored published post.
	 * @param array   $row Stored reversible history patch.
	 * @return string|WP_Error
	 */
	public static function undo_patch( $post, $row ) {
		$content = $post->post_content;
		if ( 1 !== substr_count( $content, $row['inserted_html'] ) || 1 !== substr_count( $content, $row['operation_id'] ) ) {
			return new \WP_Error( 'conflict', __( 'The inserted link was changed or duplicated. Automatic undo would be ambiguous; edit the post manually.', 'kreativ-link-audit-suggestions' ) );
		}
		$offset                  = strpos( $content, $row['inserted_html'] );
		$candidate               = clone $post;
		$candidate->post_content = substr_replace( $content, $row['original_text'], $offset, strlen( $row['inserted_html'] ) );
		$locations               = Content_Parser::locations( $candidate );
		if ( ! is_wp_error( $locations ) ) {
			foreach ( $locations as $location ) {
				if ( $offset >= $location['offset'] && $offset + strlen( $row['original_text'] ) <= $location['offset'] + strlen( $location['text'] ) ) {
					return $candidate->post_content;
				}
			}
		}
		return new \WP_Error( 'conflict', __( 'The link is no longer in a safely editable text location. Undo it manually.', 'kreativ-link-audit-suggestions' ) );
	}

	/**
	 * Save through WordPress APIs and reject unexpected filter transformations.
	 *
	 * @param int    $id WordPress post ID.
	 * @param string $content Original stored content bytes.
	 * @return void
	 * @throws \RuntimeException When saving fails or a filter changes the content.
	 */
	private static function save_post( $id, $content ) {
		wp_save_post_revision( $id );
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => $content,
				)
			),
			true
		);
		if ( is_wp_error( $result ) || ! $result ) {
			throw new \RuntimeException( esc_html__( 'WordPress could not save the post.', 'kreativ-link-audit-suggestions' ) );
		}
		clean_post_cache( $id );
		if ( get_post_field( 'post_content', $id, 'raw' ) !== $content ) {
			throw new \RuntimeException( esc_html__( 'A content filter altered the proposed change. The operation was rolled back; use the editor instead.', 'kreativ-link-audit-suggestions' ) );
		}
	}

	/**
	 * Refresh graph counts after commit or retain a durable retry task.
	 *
	 * @param int $id WordPress post ID.
	 * @return void
	 */
	private static function refresh( $id ) {
		// The content commit succeeded. An indexing failure must not report it as failed.
		try {
			Link_Index::scan_post( $id, Scanner::status()['generation'] ?? 'incremental', new URL_Resolver() );
		} catch ( \Throwable $error ) {
			Link_Index::enqueue( $id );
		}
	}
}
