<?php
/**
 * Resumable keyset-paginated analysis jobs.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Resumable keyset-paginated analysis jobs.
 */
class Scanner {
	/**
	 * Read the last durable job checkpoint.
	 *
	 * @return array
	 */
	public static function status() {
		return get_option(
			'kreativ_ilm_scan',
			array(
				'status'    => 'idle',
				'phase'     => 'index',
				'processed' => 0,
				'total'     => 0,
				'cursor'    => 0,
				'error'     => '',
			)
		);
	}

	/**
	 * Persist a checkpoint without autoloading job state.
	 *
	 * @param array $state Durable job checkpoint.
	 * @return array
	 */
	private static function save( $state ) {
		update_option( 'kreativ_ilm_scan', $state, false );
		return $state;
	}

	/**
	 * Transition scan state while holding the job lease.
	 *
	 * @param string $action Requested scan transition.
	 * @return array|WP_Error
	 */
	public static function control( $action ) {
		global $wpdb;
		$lock = new Lock( 'job' );
		if ( ! $lock->acquire() ) {
			return new \WP_Error( 'busy', __( 'A batch is currently running. Retry shortly.', 'kreativ-link-audit-suggestions' ) );
		}
		try {
			// Another request may have advanced this job while this request waited for its lease.
			wp_cache_delete( 'kreativ_ilm_scan', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$state = self::status();
			if ( 'start' === $action ) {
				if ( in_array( $state['status'], array( 'running', 'paused', 'error' ), true ) ) {
					return new \WP_Error( 'active', __( 'Resume or cancel the current scan before starting a new scan.', 'kreativ-link-audit-suggestions' ) );
				}
				$visible = Link_Index::visibility_sql();
				$state   = array(
					'status'      => 'running',
					'phase'       => 'index',
					'generation'  => wp_generate_uuid4(),
					'cursor'      => 0,
					'processed'   => 0,
					// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
					'total'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE $visible" ),
					'max_id'      => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
					'error'       => '',
					'started_at'  => current_time( 'mysql', true ),
					'config_hash' => self::config_hash(),
				);
			} elseif ( 'pause' === $action && 'running' === $state['status'] ) {
				$state['status'] = 'paused';
			} elseif ( 'resume' === $action && in_array( $state['status'], array( 'paused', 'error' ), true ) ) {
				$state['status'] = 'running';
				$state['error']  = '';
			} elseif ( 'cancel' === $action ) {
				$state['status'] = 'cancelled';
			} else {
				return new \WP_Error( 'state', __( 'This scan action is unavailable in the current state.', 'kreativ-link-audit-suggestions' ) );
			}
			if ( 'running' === $state['status'] && ! wp_next_scheduled( 'kreativ_ilm_continue' ) ) {
				wp_schedule_single_event( time() + 30, 'kreativ_ilm_continue' );
			}
			return self::save( $state );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Process one bounded batch and checkpoint each completed post.
	 *
	 * @return array
	 */
	public static function step() {
		global $wpdb;
		$lock = new Lock( 'job' );
		if ( ! $lock->acquire() ) {
			return self::status();
		}
		wp_cache_delete( 'kreativ_ilm_scan', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$state = self::status();
		try {
			if ( 'running' !== $state['status'] ) {
				if ( ! in_array( $state['status'], array( 'paused', 'error' ), true ) ) {
					self::incremental();
				}
				return $state;
			}
			$size     = Settings::get()['batch_size'];
			$resolver = new URL_Resolver();
			$docs     = Link_Index::table( 'documents' );
			if ( 'cleanup' === $state['phase'] ) {
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $docs WHERE generation<>%s ORDER BY post_id LIMIT %d", $state['generation'], $size ) );
				foreach ( $ids as $id ) {
					Link_Index::remove( (int) $id );
				}
				if ( ! $ids ) {
					$state['phase']     = 'suggest';
					$state['cursor']    = 0;
					$state['processed'] = 0;
				}
			} else {
				if ( 'index' === $state['phase'] ) {
					$visible = Link_Index::visibility_sql();
					// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p WHERE $visible AND p.ID>%d AND p.ID<=%d ORDER BY p.ID ASC LIMIT %d", $state['cursor'], $state['max_id'], $size ) );
				} else {
					// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $docs WHERE generation=%s AND post_id>%d ORDER BY post_id ASC LIMIT %d", $state['generation'], $state['cursor'], $size ) );
				}
				$started = microtime( true );
				foreach ( $ids as $id ) {
					$id = (int) $id;
					if ( 'index' === $state['phase'] ) {
						Link_Index::scan_post( $id, $state['generation'], $resolver );
						$queue = Link_Index::table( 'queue' );
						// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
						$wpdb->query( $wpdb->prepare( "DELETE FROM $queue WHERE post_id=%d AND queued_at<%s", $id, $state['started_at'] ) );
					} else {
						Suggestion_Engine::generate( $id );
					}
					$state['cursor'] = $id;
					++$state['processed'];
					// Checkpoint after every post; a killed request safely repeats at most one post.
					self::save( $state );
					if ( microtime( true ) - $started > 8 ) {
						break;
					}
				}
				if ( ! $ids ) {
					if ( 'index' === $state['phase'] ) {
						$state['phase'] = 'cleanup';
					} else {
						$state['status']       = 'completed';
						$state['completed_at'] = current_time( 'mysql', true );
						update_option( 'kreativ_ilm_last_scan', $state['completed_at'], false );
						if ( ( $state['config_hash'] ?? '' ) === self::config_hash() ) {
							delete_option( 'kreativ_ilm_refresh_needed' );
						}
					}
				}
			}
			return self::save( $state );
		} catch ( \Throwable $error ) {
			if ( 'running' !== $state['status'] ) {
				update_option( 'kreativ_ilm_incremental_error', $error->getMessage(), false );
				$state['error'] = $error->getMessage();
				return $state;
			}
			$state['status'] = 'error';
			$state['error']  = $error->getMessage();
			return self::save( $state );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Drain a bounded dirty queue and refresh related suggestions.
	 *
	 * @return void
	 * @throws \Throwable When a post fails; its retry task is retained.
	 */
	private static function incremental() {
		global $wpdb;
		$table = Link_Index::table( 'queue' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$rows       = $wpdb->get_results( $wpdb->prepare( "SELECT post_id,needs_index FROM $table ORDER BY needs_index DESC,post_id ASC LIMIT %d", Settings::get()['batch_size'] ), ARRAY_A );
		$state      = self::status();
		$generation = $state['generation'] ?? 'incremental';
		$started    = microtime( true );
		delete_option( 'kreativ_ilm_incremental_error' );
		foreach ( $rows as $row ) {
			$id = (int) $row['post_id'];
			$wpdb->delete( $table, array( 'post_id' => $id ), array( '%d' ) );
			try {
				if ( $row['needs_index'] ) {
					Link_Index::scan_post( $id, $generation, new URL_Resolver() );
					$post = get_post( $id );
					if ( Link_Index::eligible( $post ) ) {
						foreach ( Suggestion_Engine::candidates( $id, Suggestion_Engine::features( $post ) ) as $candidate ) {
							Link_Index::enqueue( $candidate, false );
						}
					}
				}
				$suggestions = Link_Index::table( 'suggestions' );
				if ( $row['needs_index'] ) {
					$wpdb->delete( $suggestions, array( 'target_id' => $id ), array( '%d' ) );
				}
				Suggestion_Engine::generate( $id );
			} catch ( \Throwable $error ) {
				Link_Index::enqueue( $id );
				throw $error;
			}
			if ( microtime( true ) - $started > 8 ) {
				break;
			}
		}
	}

	/**
	 * Fingerprint the configuration used by a complete scan.
	 *
	 * @return string
	 */
	private static function config_hash() {
		return hash( 'sha256', wp_json_encode( array( Settings::get(), home_url(), get_option( 'permalink_structure' ) ) ) );
	}
}
