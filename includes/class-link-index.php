<?php
/**
 * Indexed stored-content graph.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Indexed stored-content graph.
 */
class Link_Index {
	/**
	 * Return a trusted site-prefixed identifier from a fixed allowlist.
	 *
	 * @param string $name Allowlisted custom-table suffix.
	 * @return string
	 * @throws \InvalidArgumentException For an unknown table suffix.
	 */
	public static function table( $name ) {
		global $wpdb;
		if ( ! in_array( $name, array( 'documents', 'links', 'terms', 'suggestions', 'history', 'queue' ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown table.' );
		}
		return $wpdb->prefix . 'kreativ_ilm_' . $name;
	}

	/**
	 * Check live publication status, enabled public types, and exclusions.
	 *
	 * @param WP_Post $post Stored published post.
	 * @return bool
	 */
	public static function eligible( $post ) {
		if ( ! $post || 'publish' !== $post->post_status ) {
			return false;
		}
		$settings = Settings::get();
		$type     = get_post_type_object( $post->post_type );
		return $type && $type->public && 'attachment' !== $post->post_type && in_array( $post->post_type, $settings['post_types'], true ) && ! in_array( (int) $post->ID, $settings['excluded_ids'], true ) && ! array_intersect( $settings['excluded_categories'], wp_get_post_categories( $post->ID ) );
	}

	/**
	 * Coalesce dirty posts without downgrading an indexing task.
	 *
	 * @param int  $id WordPress post ID.
	 * @param bool $needs_index Whether graph indexing is required before suggestions.
	 * @return void
	 */
	public static function enqueue( $id, $needs_index = true ) {
		global $wpdb;
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		// Network-active plugins can receive save hooks after switch_to_blog(), before a site's first request.
		if ( get_option( 'kreativ_ilm_db_version' ) !== KREATIV_ILM_VERSION ) {
			Activator::install();
			Plugin::schedule();
		}
		$table = self::table( 'queue' );
		if ( $needs_index ) {
			$wpdb->replace(
				$table,
				array(
					'post_id'     => $id,
					'queued_at'   => current_time( 'mysql', true ),
					'needs_index' => 1,
				),
				array( '%d', '%s', '%d' )
			);
		} else {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (post_id,queued_at,needs_index) VALUES (%d,%s,0)", $id, current_time( 'mysql', true ) ) );
		}
	}

	/**
	 * Invalidate suggestions and queue sources affected by destination changes.
	 *
	 * @param int $id WordPress post ID.
	 * @return void
	 */
	public static function invalidate( $id ) {
		global $wpdb;
		self::enqueue( $id );
		$queue       = self::table( 'queue' );
		$links       = self::table( 'links' );
		$suggestions = self::table( 'suggestions' );
		// Existing incoming sources must be re-resolved when this post's URL/status changes.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$wpdb->query( $wpdb->prepare( "INSERT INTO $queue (post_id,queued_at,needs_index) SELECT DISTINCT source_id,%s,1 FROM $links WHERE target_id=%d AND source_id<>%d ON DUPLICATE KEY UPDATE needs_index=1", current_time( 'mysql', true ), $id, $id ) );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $suggestions WHERE source_id=%d OR target_id=%d", $id, $id ) );
	}

	/**
	 * Remove a post and its edges from analysis only.
	 *
	 * @param int $id WordPress post ID.
	 * @return void
	 */
	public static function remove( $id ) {
		global $wpdb;
		foreach ( array( 'documents', 'terms' ) as $name ) {
			$wpdb->delete( self::table( $name ), array( 'post_id' => $id ), array( '%d' ) );
		}
		foreach ( array( 'links', 'suggestions' ) as $name ) {
			$table = self::table( $name );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE source_id = %d OR target_id = %d", $id, $id ) );
		}
	}

	/**
	 * Replace one post’s graph and term features as a transaction.
	 *
	 * @param int   $id WordPress post ID.
	 * @param mixed $generation Internal method argument.
	 * @param mixed $resolver Internal method argument.
	 * @return void
	 * @throws \Throwable On a failed replacement; the transaction is rolled back.
	 */
	public static function scan_post( $id, $generation, $resolver ) {
		global $wpdb;
		$post = get_post( $id );
		if ( ! self::eligible( $post ) ) {
			self::remove( $id );
			return;
		}
		$links = array();
		$self  = 0;
		foreach ( Content_Parser::links( $post->post_content ) as $link ) {
			$target = $resolver->resolve( $link['url'], $id );
			if ( ! $target || ! self::eligible( get_post( $target ) ) ) {
				continue;
			}
			if ( $id === $target ) {
				++$self;
			}
			$links[] = array(
				'source_id'  => $id,
				'target_id'  => $target,
				'url'        => $link['url'],
				'anchor'     => $link['anchor'],
				'generation' => $generation,
			);
		}
		$terms = Suggestion_Engine::features( $post );
		self::checked( $wpdb->query( 'START TRANSACTION' ) );
		try {
			foreach ( array( 'links', 'suggestions' ) as $table ) {
				self::checked( $wpdb->delete( self::table( $table ), array( 'source_id' => $id ), array( '%d' ) ) );
			}
			self::checked( $wpdb->delete( self::table( 'terms' ), array( 'post_id' => $id ), array( '%d' ) ) );
			foreach ( $links as $link ) {
				self::checked( $wpdb->insert( self::table( 'links' ), $link ) );
			}
			foreach ( $terms as $kind => $tokens ) {
				foreach ( $tokens as $token ) {
					self::checked(
						$wpdb->insert(
							self::table( 'terms' ),
							array(
								'post_id' => $id,
								'kind'    => $kind,
								'token'   => $token,
							)
						)
					);
				}
			}
			self::checked(
				$wpdb->replace(
					self::table( 'documents' ),
					array(
						'post_id'        => $id,
						'generation'     => $generation,
						'content_hash'   => hash( 'sha256', $post->post_content ),
						'outgoing'       => count( $links ) - $self,
						'unique_targets' => count(
							array_unique(
								array_column(
									array_filter(
										$links,
										static function ( $link ) use ( $id ) {
											return $id !== $link['target_id'];
										}
									),
									'target_id'
								)
							)
						),
						'self_links'     => $self,
						'analyzed_at'    => current_time( 'mysql', true ),
					)
				)
			);
			self::checked( $wpdb->query( 'COMMIT' ) );
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}

	/**
	 * Turn failed database writes into recoverable batch errors.
	 *
	 * @param mixed $result WordPress database write result.
	 * @return mixed
	 * @throws \RuntimeException When the database reports a failed write.
	 */
	public static function checked( $result ) {
		if ( false === $result ) {
			throw new \RuntimeException( esc_html__( 'The database write failed. Please retry after checking database availability.', 'kreativ-link-audit-suggestions' ) );
		}
		return $result;
	}

	/**
	 * Check current stored content for an existing destination, ignoring report exclusions.
	 *
	 * @param mixed $source Source post or ID, as required by the caller.
	 * @param mixed $target Destination post or ID, as required by the caller.
	 * @return bool
	 */
	public static function has_link( $source, $target ) {
		$resolver = new URL_Resolver( 1000, false );
		foreach ( Content_Parser::links( get_post_field( 'post_content', $source ) ) as $link ) {
			if ( $target === $resolver->resolve( $link['url'], $source ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build a prepared live-publication predicate using a validated table alias.
	 *
	 * @param string $alias Validated internal SQL table alias.
	 * @return string
	 * @throws \InvalidArgumentException For an invalid table alias.
	 */
	public static function visibility_sql( $alias = 'p' ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-z]{1,3}$/D', $alias ) ) {
			throw new \InvalidArgumentException( 'Invalid table alias.' );
		}
		$settings = Settings::get();
		$types    = array_values(
			array_filter(
				$settings['post_types'],
				static function ( $type ) {
					$object = get_post_type_object( $type );
					return $object && $object->public && 'attachment' !== $type;
				}
			)
		);
		if ( ! $types ) {
			return '1=0';
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$sql = $wpdb->prepare( "$alias.post_status = 'publish' AND $alias.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', $types );
		if ( $settings['excluded_ids'] ) {
			$sql .= " AND $alias.ID NOT IN (" . implode( ',', array_map( 'absint', $settings['excluded_ids'] ) ) . ')';
		}
		if ( $settings['excluded_categories'] ) {
			$sql .= " AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} xr INNER JOIN {$wpdb->term_taxonomy} xt ON xr.term_taxonomy_id=xt.term_taxonomy_id WHERE xr.object_id=$alias.ID AND xt.taxonomy='category' AND xt.term_id IN (" . implode( ',', array_map( 'absint', $settings['excluded_categories'] ) ) . '))';
		}
		return $sql;
	}

	/**
	 * Read a paginated graph report with whitelisted filtering and sorting.
	 *
	 * @param array $filters Sanitized, read-only report filters.
	 * @param int   $limit Maximum number of lookups or returned rows.
	 * @param int   $offset Zero-based report row offset.
	 * @return array
	 */
	public static function report( $filters = array(), $limit = 20, $offset = 0 ) {
		global $wpdb;
		$docs           = self::table( 'documents' );
		$links          = self::table( 'links' );
		$suggestions    = self::table( 'suggestions' );
		$source_visible = self::visibility_sql( 'sp' );
		$incoming       = "(SELECT COUNT(*) FROM $links il INNER JOIN {$wpdb->posts} sp ON sp.ID=il.source_id WHERE il.target_id=p.ID AND il.source_id<>il.target_id AND $source_visible)";
		$available      = "(SELECT COUNT(*) FROM $suggestions sg INNER JOIN {$wpdb->posts} ss ON ss.ID=sg.source_id INNER JOIN {$wpdb->posts} st ON st.ID=sg.target_id WHERE sg.target_id=p.ID AND " . self::visibility_sql( 'ss' ) . ' AND ' . self::visibility_sql( 'st' ) . ')';
		$where          = self::visibility_sql();
		if ( ! empty( $filters['search'] ) ) {
			$where .= $wpdb->prepare( ' AND p.post_title LIKE %s', '%' . $wpdb->esc_like( $filters['search'] ) . '%' );
		}
		if ( ! empty( $filters['post_type'] ) ) {
			$where .= $wpdb->prepare( ' AND p.post_type=%s', $filters['post_type'] );
		}
		foreach ( array(
			'category' => 'category',
			'tag'      => 'post_tag',
		) as $key => $taxonomy ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$term_value = (string) $filters[ $key ];
				$term       = ctype_digit( $term_value ) ? get_term( (int) $term_value, $taxonomy ) : get_term_by( 'name', $term_value, $taxonomy );
				$term_id    = $term && ! is_wp_error( $term ) ? (int) $term->term_id : 0;
				$where     .= $wpdb->prepare( " AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id=tt.term_taxonomy_id WHERE tr.object_id=p.ID AND tt.taxonomy=%s AND tt.term_id=%d)", $taxonomy, $term_id );
			}
		}
		foreach ( array(
			'after'  => '>=',
			'before' => '<=',
		) as $key => $operator ) {
			if ( ! empty( $filters[ $key ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters[ $key ] ) ) {
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
				$where .= $wpdb->prepare( " AND p.post_date $operator %s", $filters[ $key ] . ( 'before' === $key ? ' 23:59:59' : ' 00:00:00' ) );
			}
		}
		$kind = $filters['kind'] ?? '';
		if ( 'orphaned' === $kind ) {
			$where .= " AND $incoming=0";
		}
		if ( 'weak' === $kind ) {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
			$where .= $wpdb->prepare( " AND $incoming<%d", Settings::get()['weak_threshold'] );
		}
		if ( 'excessive' === $kind ) {
			$where .= $wpdb->prepare( ' AND d.outgoing>%d', Settings::get()['excessive_outgoing'] );
		}
		if ( 'linked' === $kind ) {
			$where .= ' AND d.outgoing>0';
		}
		$sorts = array(
			'title'    => 'p.post_title',
			'incoming' => 'incoming',
			'outgoing' => 'd.outgoing',
			'date'     => 'p.post_date',
			'modified' => 'p.post_modified',
		);
		$sort  = $sorts[ $filters['sort'] ?? '' ] ?? 'incoming';
		$order = 'desc' === ( $filters['order'] ?? '' ) ? 'DESC' : 'ASC';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $docs d INNER JOIN {$wpdb->posts} p ON p.ID=d.post_id WHERE $where" );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID,p.post_title,p.post_type,p.post_date,p.post_modified,d.*, $incoming AS incoming, $available AS suggestions FROM $docs d INNER JOIN {$wpdb->posts} p ON p.ID=d.post_id WHERE $where ORDER BY $sort $order,p.ID ASC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		return array(
			'rows'  => $rows,
			'total' => $count,
		);
	}
}
