<?php
/**
 * Native WordPress administration and authenticated AJAX.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Native WordPress administration and authenticated AJAX.
 */
class Admin {
	/**
	 * Provide a useful accessible name for untitled content.
	 *
	 * @param string $title Stored post title.
	 * @param int    $id Post ID.
	 * @return string
	 */
	private static function post_label( $title, $id ) {
		/* translators: %d: post ID. */
		return '' !== trim( $title ) ? $title : sprintf( __( 'Post #%d', 'kreativ-link-audit-suggestions' ), $id );
	}
	/**
	 * Return translated administration page labels.
	 *
	 * @return array
	 */
	private static function pages() {
		return array(
			'dashboard'   => __( 'Dashboard', 'kreativ-link-audit-suggestions' ),
			'orphaned'    => __( 'Orphaned Content', 'kreativ-link-audit-suggestions' ),
			'weak'        => __( 'Weak Links', 'kreativ-link-audit-suggestions' ),
			'suggestions' => __( 'Suggestions', 'kreativ-link-audit-suggestions' ),
			'explorer'    => __( 'Link Explorer', 'kreativ-link-audit-suggestions' ),
			'history'     => __( 'History', 'kreativ-link-audit-suggestions' ),
			'settings'    => __( 'Settings', 'kreativ-link-audit-suggestions' ),
		);
	}

	/**
	 * Register capability-protected navigation.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page( __( 'Internal Links', 'kreativ-link-audit-suggestions' ), __( 'Internal Links Manager', 'kreativ-link-audit-suggestions' ), 'manage_options', 'kreativ-ilm', array( __CLASS__, 'render' ), 'dashicons-admin-links', 80 );
		foreach ( self::pages() as $key => $title ) {
			add_submenu_page( 'kreativ-ilm', $title, $title, 'manage_options', 'dashboard' === $key ? 'kreativ-ilm' : 'kreativ-ilm-' . $key, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Build an administration report URL.
	 *
	 * @param string $page Allowlisted admin page key.
	 * @param array  $args Settings field arguments.
	 * @return string
	 */
	public static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'dashboard' === $page ? 'kreativ-ilm' : 'kreativ-ilm-' . $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Load local assets only on plugin administration pages.
	 *
	 * @param string $hook Current WordPress admin hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'kreativ-ilm' ) ) {
			return;
		}
		wp_enqueue_style( 'kreativ-ilm', plugins_url( 'admin/css/admin.css', KREATIV_ILM_FILE ), array(), KREATIV_ILM_VERSION );
		wp_enqueue_script( 'kreativ-ilm', plugins_url( 'admin/js/admin.js', KREATIV_ILM_FILE ), array( 'wp-a11y' ), KREATIV_ILM_VERSION, true );
		wp_localize_script(
			'kreativ-ilm',
			'kreativILM',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'kreativ_ilm' ),
				'state' => Scanner::status(),
				'text'  => array(
					'network'           => __( 'Request failed. Refresh the reports to check the saved state before retrying.', 'kreativ-link-audit-suggestions' ),
					'confirmUndo'       => __( 'Remove this plugin-created link while preserving other edits?', 'kreativ-link-audit-suggestions' ),
					'confirmInsert'     => __( 'Confirm insertion', 'kreativ-link-audit-suggestions' ),
					'preview'           => __( 'Review the exact content change', 'kreativ-link-audit-suggestions' ),
					'before'            => __( 'Before', 'kreativ-link-audit-suggestions' ),
					'after'             => __( 'After', 'kreativ-link-audit-suggestions' ),
					'close'             => __( 'Close', 'kreativ-link-audit-suggestions' ),
					'complete'          => __( 'Scan completed. Reload the reports to see current results.', 'kreativ-link-audit-suggestions' ),
					'refresh'           => __( 'Refresh reports', 'kreativ-link-audit-suggestions' ),
					'updated'           => __( 'An update batch has finished. Refresh reports to see current results.', 'kreativ-link-audit-suggestions' ),
					/* translators: 1: scan phase, 2: processed posts, 3: total posts. */
					'progress'          => __( '%1$s: %2$d of %3$d posts', 'kreativ-link-audit-suggestions' ),
					'dialogUnavailable' => __( 'This browser cannot show the insertion preview. Use a browser with dialog support or edit the source manually.', 'kreativ-link-audit-suggestions' ),
					'phases'            => array(
						'index'   => __( 'Indexing content', 'kreativ-link-audit-suggestions' ),
						'cleanup' => __( 'Removing stale records', 'kreativ-link-audit-suggestions' ),
						'suggest' => __( 'Finding suggestions', 'kreativ-link-audit-suggestions' ),
					),
					'states'            => array(
						'idle'      => __( 'Ready to scan', 'kreativ-link-audit-suggestions' ),
						'running'   => __( 'Running', 'kreativ-link-audit-suggestions' ),
						'paused'    => __( 'Paused', 'kreativ-link-audit-suggestions' ),
						'error'     => __( 'Needs attention', 'kreativ-link-audit-suggestions' ),
						'cancelled' => __( 'Cancelled', 'kreativ-link-audit-suggestions' ),
						'completed' => __( 'Completed', 'kreativ-link-audit-suggestions' ),
					),
				),
			)
		);
	}

	/**
	 * Dispatch nonce-protected actions with capability checks.
	 *
	 * @return void
	 */
	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Administrator access is required.', 'kreativ-link-audit-suggestions' ) ), 403 );
		}
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Use POST for this action.', 'kreativ-link-audit-suggestions' ) ), 405 );
		}
		check_ajax_referer( 'kreativ_ilm', 'nonce' );
		$task = sanitize_key( wp_unslash( $_POST['task'] ?? '' ) );
		try {
			if ( in_array( $task, array( 'start', 'pause', 'resume', 'cancel' ), true ) ) {
				$result = Scanner::control( $task );
			} elseif ( 'step' === $task ) {
				$result = Scanner::step();
			} elseif ( 'status' === $task ) {
				$result = Scanner::status();
			} elseif ( 'preview' === $task ) {
				$result = Content_Editor::preview( absint( $_POST['source'] ?? 0 ), absint( $_POST['target'] ?? 0 ) );
			} elseif ( 'insert_high_score' === $task ) {
				$result = Content_Editor::insert_high_score( absint( $_POST['source'] ?? 0 ), absint( $_POST['target'] ?? 0 ) );
			} elseif ( in_array( $task, array( 'insert', 'undo' ), true ) ) {
				$operation = sanitize_text_field( wp_unslash( $_POST['operation'] ?? '' ) );
				if ( ! wp_is_uuid( $operation ) ) {
					$result = new \WP_Error( 'operation', __( 'Invalid operation identifier.', 'kreativ-link-audit-suggestions' ) );
				} else {
					$result = 'insert' === $task ? Content_Editor::insert( $operation ) : Content_Editor::undo( $operation );
				}
			} else {
				$result = new \WP_Error( 'task', __( 'Unknown action.', 'kreativ-link-audit-suggestions' ) );
			}
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}
			wp_send_json_success( $result );
		} catch ( \Throwable $error ) {
			wp_send_json_error( array( 'message' => __( 'The operation could not finish. Check the scan status and retry.', 'kreativ-link-audit-suggestions' ) ), 500 );
		}
	}

	/**
	 * Sanitize read-only report filters.
	 *
	 * @return array
	 */
	public static function filters() {
		$filters = array();
		foreach ( array( 'search', 'post_type', 'sort', 'order', 'after', 'before', 'kind', 'category', 'tag', 'quick' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized filters do not mutate state.
			$filters[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ?? '' ) );
		} // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report filters.
		foreach ( array( 'source', 'target' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized filters do not mutate state.
			$filters[ $key ] = absint( $_GET[ $key ] ?? 0 );
		} // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $filters;
	}

	/**
	 * Render the selected capability-protected administration page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'kreativ-link-audit-suggestions' ) );
		}
		$slug  = sanitize_key( wp_unslash( $_GET['page'] ?? 'kreativ-ilm' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page  = 'kreativ-ilm' === $slug ? 'dashboard' : str_replace( 'kreativ-ilm-', '', $slug );
		$pages = self::pages();
		if ( ! isset( $pages[ $page ] ) ) {
			return;
		}
		echo '<div class="wrap kilm"><h1>' . esc_html__( 'Internal Links', 'kreativ-link-audit-suggestions' ) . ' <span class="kilm-subtitle">' . esc_html( $pages[ $page ] ) . '</span></h1>';
		echo '<div id="kilm-message" class="notice inline" tabindex="-1" hidden></div>';
		global $wpdb;
		$queue = Link_Index::table( 'queue' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $queue" );
		if ( $pending ) {
			/* translators: %d: number of queued posts. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( '%d posts await incremental analysis. Counts may reflect the previous content version until those updates finish.', 'kreativ-link-audit-suggestions' ), $pending ) ) . '</p></div>';
		}
		if ( get_option( 'kreativ_ilm_refresh_needed' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Analysis settings or permalinks changed. Run a complete refresh to rebuild the index.', 'kreativ-link-audit-suggestions' ) . '</p></div>';
		}
		$incremental_error = get_option( 'kreativ_ilm_incremental_error' );
		if ( $incremental_error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $incremental_error ) . '</p></div>';
		}
		echo '<p class="description">' . esc_html__( 'Analysis covers stored published content, not navigation menus, theme templates, rendered shortcodes, or page-builder metadata. Counts exclude self-links; self-links are reported separately.', 'kreativ-link-audit-suggestions' ) . '</p>';
		if ( 'settings' === $page ) {
			echo '<form action="options.php" method="post">';
			settings_fields( 'kreativ_ilm' );
			do_settings_sections( 'kreativ-ilm-settings' );
			submit_button();
			echo '</form>';
			echo '<h2>' . esc_html__( 'Refresh analysis cache', 'kreativ-link-audit-suggestions' ) . '</h2><p>' . esc_html__( 'A complete scan replaces cached analysis in batches. It never changes post content.', 'kreativ-link-audit-suggestions' ) . '</p>';
			self::scan_panel();
		} elseif ( 'dashboard' === $page ) {
			self::dashboard();
		} elseif ( 'suggestions' === $page || 'history' === $page ) {
			self::records( $page );
		} elseif ( 'explorer' === $page && ! empty( $_GET['post_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report selection.
			self::details( absint( $_GET['post_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post ID.
		} else {
			self::report( $page );
		}
		echo '</div>';
	}

	/**
	 * Render accessible progress and scan controls.
	 *
	 * @return void
	 */
	private static function scan_panel() {
		echo '<section class="kilm-panel" aria-labelledby="kilm-scan-title"><h2 id="kilm-scan-title">' . esc_html__( 'Content scan', 'kreativ-link-audit-suggestions' ) . '</h2><p id="kilm-scan-status" tabindex="-1"></p><progress id="kilm-progress" value="0" max="100" aria-label="' . esc_attr__( 'Current scan phase progress', 'kreativ-link-audit-suggestions' ) . '"></progress><div class="kilm-actions">';
		foreach ( array(
			'start'  => __( 'Complete refresh', 'kreativ-link-audit-suggestions' ),
			'pause'  => __( 'Pause', 'kreativ-link-audit-suggestions' ),
			'resume' => __( 'Resume', 'kreativ-link-audit-suggestions' ),
			'cancel' => __( 'Cancel', 'kreativ-link-audit-suggestions' ),
			'step'   => __( 'Process pending updates', 'kreativ-link-audit-suggestions' ),
		) as $action => $label ) {
			echo '<button type="button" class="button ' . ( 'start' === $action ? 'button-primary' : '' ) . '" data-scan="' . esc_attr( $action ) . '">' . esc_html( $label ) . '</button> ';
		}
		echo '</div><p class="description">' . esc_html__( 'Progress is saved after each post. You can close this page; WordPress cron continues active scans when the site receives traffic. Reports may be partial during a refresh.', 'kreativ-link-audit-suggestions' ) . '</p></section>';
	}

	/**
	 * Summarize graph health with links to actionable reports.
	 *
	 * @return void
	 */
	private static function dashboard() {
		global $wpdb;
		self::scan_panel();
		$all       = Link_Index::report( array(), 1 );
		$orphans   = Link_Index::report( array( 'kind' => 'orphaned' ), 1 );
		$weak      = Link_Index::report( array( 'kind' => 'weak' ), 1 );
		$excessive = Link_Index::report( array( 'kind' => 'excessive' ), 1 );
		$table     = Link_Index::table( 'documents' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$total_links = (int) $wpdb->get_var( "SELECT SUM(d.outgoing) FROM $table d INNER JOIN {$wpdb->posts} p ON p.ID=d.post_id WHERE " . Link_Index::visibility_sql() );
		$suggestions = Records::query( 'suggestions', array(), 1 );
		$last        = get_option( 'kreativ_ilm_last_scan' );
		$stats       = array(
			array( __( 'Analyzed posts', 'kreativ-link-audit-suggestions' ), $all['total'], 'explorer', array() ),
			array( __( 'Internal content links', 'kreativ-link-audit-suggestions' ), $total_links, 'explorer', array( 'kind' => 'linked' ) ),
			array(
				__( 'Average links per post', 'kreativ-link-audit-suggestions' ),
				$all['total'] ? round( $total_links / $all['total'], 1 ) : 0,
				'explorer',
				array(
					'sort'  => 'outgoing',
					'order' => 'desc',
				),
			),
			array( __( 'No incoming content links', 'kreativ-link-audit-suggestions' ), $orphans['total'], 'orphaned', array() ),
			array( __( 'Below incoming threshold', 'kreativ-link-audit-suggestions' ), $weak['total'], 'weak', array() ),
			array( __( 'Excessive outgoing links', 'kreativ-link-audit-suggestions' ), $excessive['total'], 'explorer', array( 'kind' => 'excessive' ) ),
			array( __( 'Available suggestions', 'kreativ-link-audit-suggestions' ), $suggestions['total'], 'suggestions', array() ),
			array(
				__( 'Last completed scan', 'kreativ-link-audit-suggestions' ),
				$last ? get_date_from_gmt( $last, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : __( 'Not scanned yet', 'kreativ-link-audit-suggestions' ),
				'explorer',
				array(
					'sort'  => 'modified',
					'order' => 'desc',
				),
			),
		);
		echo '<div class="kilm-stats">';
		foreach ( $stats as $stat ) {
			echo '<a class="kilm-stat" href="' . esc_url( self::url( $stat[2], $stat[3] ) ) . '"><strong>' . esc_html( $stat[1] ) . '</strong><span>' . esc_html( $stat[0] ) . '</span></a>';
		}
		echo '</div><section class="kilm-panel"><h2>' . esc_html__( 'Linking health summary', 'kreativ-link-audit-suggestions' ) . '</h2><p>';
		if ( ! $all['total'] ) {
			esc_html_e( 'Run your first scan to find content that may benefit from internal links.', 'kreativ-link-audit-suggestions' );
		} else {
			/* translators: 1: orphan count, 2: weak count, 3: excessive outgoing count. */
			echo esc_html( sprintf( __( '%1$d posts have no detected incoming content links; %2$d fall below your incoming threshold (including orphans); %3$d exceed your outgoing threshold.', 'kreativ-link-audit-suggestions' ), $orphans['total'], $weak['total'], $excessive['total'] ) );
		}
		echo '</p><p class="description">' . esc_html__( 'These are editorial review signals, not an SEO ranking score. An orphan in this report may still be reachable through menus, archives, or search.', 'kreativ-link-audit-suggestions' ) . '</p></section>';
	}

	/**
	 * Render searchable report controls.
	 *
	 * @param string $page Allowlisted admin page key.
	 * @param array  $filters Sanitized, read-only report filters.
	 * @param bool   $taxonomies Whether category and tag filters are available.
	 * @return void
	 */
	private static function filter_form( $page, $filters, $taxonomies = false ) {
		echo '<form method="get" class="kilm-filters"><input type="hidden" name="page" value="' . esc_attr( 'kreativ-ilm-' . $page ) . '">';
		foreach ( array( 'source', 'target', 'kind' ) as $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $filters[ $key ] ) . '">';
			}
		}
		echo '<label>' . esc_html__( 'Search titles', 'kreativ-link-audit-suggestions' ) . '<input type="search" name="search" value="' . esc_attr( $filters['search'] ) . '"></label>';
		if ( 'suggestions' === $page ) {
			echo '<label><input type="checkbox" name="quick" value="1" ' . checked( $filters['quick'], '1', false ) . '> ' . esc_html__( 'High-scoring suggestions with an insertion point', 'kreativ-link-audit-suggestions' ) . '</label>';
		}
		if ( ! in_array( $page, array( 'history', 'suggestions' ), true ) ) {
			echo '<label>' . esc_html__( 'Post type', 'kreativ-link-audit-suggestions' ) . '<select name="post_type"><option value="">' . esc_html__( 'All enabled types', 'kreativ-link-audit-suggestions' ) . '</option>';
			foreach ( Settings::get()['post_types'] as $type ) {
				$object = get_post_type_object( $type );
				if ( $object ) {
					echo '<option value="' . esc_attr( $type ) . '" ' . selected( $filters['post_type'], $type, false ) . '>' . esc_html( $object->labels->singular_name ) . '</option>';
				}
			}
			echo '</select></label>';
			foreach ( array(
				'after'  => __( 'Published from', 'kreativ-link-audit-suggestions' ),
				'before' => __( 'Published through', 'kreativ-link-audit-suggestions' ),
			) as $key => $label ) {
				echo '<label>' . esc_html( $label ) . '<input type="date" name="' . esc_attr( $key ) . '" value="' . esc_attr( $filters[ $key ] ) . '"></label>';
			}
			if ( $taxonomies ) {
				foreach ( array(
					'category' => __( 'Category name or ID', 'kreativ-link-audit-suggestions' ),
					'tag'      => __( 'Tag name or ID', 'kreativ-link-audit-suggestions' ),
				) as $key => $label ) {
					echo '<label>' . esc_html( $label ) . '<input type="text" name="' . esc_attr( $key ) . '" value="' . esc_attr( $filters[ $key ] ) . '"></label>';
				}
			}
			echo '<label>' . esc_html__( 'Sort by', 'kreativ-link-audit-suggestions' ) . '<select name="sort">';
			foreach ( array(
				'incoming' => __( 'Incoming links', 'kreativ-link-audit-suggestions' ),
				'outgoing' => __( 'Outgoing links', 'kreativ-link-audit-suggestions' ),
				'title'    => __( 'Title', 'kreativ-link-audit-suggestions' ),
				'date'     => __( 'Publication date', 'kreativ-link-audit-suggestions' ),
				'modified' => __( 'Last modified', 'kreativ-link-audit-suggestions' ),
			) as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '" ' . selected( $filters['sort'], $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></label><label>' . esc_html__( 'Order', 'kreativ-link-audit-suggestions' ) . '<select name="order"><option value="asc">' . esc_html__( 'Ascending', 'kreativ-link-audit-suggestions' ) . '</option><option value="desc" ' . selected( $filters['order'], 'desc', false ) . '>' . esc_html__( 'Descending', 'kreativ-link-audit-suggestions' ) . '</option></select></label>';
		}
		echo '<button class="button" type="submit">' . esc_html__( 'Filter', 'kreativ-link-audit-suggestions' ) . '</button><a class="button" href="' . esc_url( self::url( $page ) ) . '">' . esc_html__( 'Reset', 'kreativ-link-audit-suggestions' ) . '</a></form>';
	}

	/**
	 * Render a nonce-bound filtered CSV download URL.
	 *
	 * @param string $kind Allowlisted report kind.
	 * @param array  $filters Sanitized, read-only report filters.
	 * @return void
	 */
	private static function export_link( $kind, $filters ) {
		$url = wp_nonce_url(
			add_query_arg(
				array_merge(
					$filters,
					array(
						'action' => 'kreativ_ilm_export',
						'report' => $kind,
					)
				),
				admin_url( 'admin-post.php' )
			),
			'kreativ_ilm_export'
		);
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Export filtered CSV', 'kreativ-link-audit-suggestions' ) . '</a></p>';
	}

	/**
	 * Render bounded report navigation and useful empty states.
	 *
	 * @param int $total Total matching records.
	 * @param int $page_number Current one-based page number.
	 * @return void
	 */
	private static function pagination( $total, $page_number ) {
		if ( ! $total ) {
			echo '<p class="kilm-empty">' . esc_html__( 'No matching records. Run a scan or adjust the filters.', 'kreativ-link-audit-suggestions' ) . '</p>';
			return;
		}
		/* translators: %d: record count. */
		echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Report pages', 'kreativ-link-audit-suggestions' ) . '"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( sprintf( __( '%d records', 'kreativ-link-audit-suggestions' ), $total ) ) . '</span> ';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $page_number,
					'total'   => max( 1, (int) ceil( $total / 20 ) ),
				)
			)
		);
		echo '</div></nav>';
	}

	/**
	 * Render paginated content-link metrics.
	 *
	 * @param string $page Allowlisted admin page key.
	 * @return void
	 */
	private static function report( $page ) {
		$filters = self::filters();
		if ( in_array( $page, array( 'orphaned', 'weak' ), true ) ) {
			$filters['kind'] = $page;
		}
		if ( 'orphaned' === $page ) {
			echo '<p>' . esc_html__( 'An orphan means no incoming internal content links were detected by this plugin. It does not mean the page is inaccessible to users or search engines.', 'kreativ-link-audit-suggestions' ) . '</p>';
		}
		self::filter_form( $page, $filters, 'weak' === $page );
		self::export_link( $page, $filters );
		$number = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data   = Link_Index::report( $filters, 20, ( $number - 1 ) * 20 );
		echo '<div class="kilm-table" role="region" tabindex="0" aria-label="' . esc_attr__( 'Scrollable link report', 'kreativ-link-audit-suggestions' ) . '"><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Internal content link report', 'kreativ-link-audit-suggestions' ) . '</caption><thead><tr>';
		foreach ( array( __( 'Post', 'kreativ-link-audit-suggestions' ), __( 'Published / modified', 'kreativ-link-audit-suggestions' ), __( 'Incoming', 'kreativ-link-audit-suggestions' ), __( 'Outgoing / unique / self', 'kreativ-link-audit-suggestions' ), __( 'Status', 'kreativ-link-audit-suggestions' ), __( 'Suggestions', 'kreativ-link-audit-suggestions' ) ) as $title ) {
			echo '<th scope="col">' . esc_html( $title ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$row['post_title'] = self::post_label( $row['post_title'], $row['ID'] );
			echo '<tr><th scope="row"><a href="' . esc_url( self::url( 'explorer', array( 'post_id' => $row['ID'] ) ) ) . '"><strong>' . esc_html( $row['post_title'] ? $row['post_title'] : __( '(no title)', 'kreativ-link-audit-suggestions' ) ) . '</strong></a><br><span class="description">' . esc_html( $row['post_type'] ) . '</span><div class="row-actions"><a href="' . esc_url( get_edit_post_link( $row['ID'] ) ) . '">' . esc_html__( 'Edit Post', 'kreativ-link-audit-suggestions' ) . '</a> | <a href="' . esc_url( get_permalink( $row['ID'] ) ) . '">' . esc_html__( 'View Post', 'kreativ-link-audit-suggestions' ) . '</a></div></th><td>' . esc_html( $row['post_date'] ) . '<br>' . esc_html( $row['post_modified'] ) . '</td><td>' . esc_html( $row['incoming'] ) . '</td><td>' . esc_html( $row['outgoing'] . ' / ' . $row['unique_targets'] . ' / ' . $row['self_links'] ) . '</td><td>' . esc_html( 0 === (int) $row['incoming'] ? __( 'Orphaned', 'kreativ-link-audit-suggestions' ) : ( $row['incoming'] < Settings::get()['weak_threshold'] ? __( 'Weakly linked', 'kreativ-link-audit-suggestions' ) : __( 'Linked', 'kreativ-link-audit-suggestions' ) ) ) . '</td><td><a href="' . esc_url( self::url( 'suggestions', array( 'target' => $row['ID'] ) ) ) . '">' . esc_html( $row['suggestions'] ) . ' — ' . esc_html__( 'View Suggestions', 'kreativ-link-audit-suggestions' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
		self::pagination( $data['total'], $number );
	}

	/**
	 * Render suggestions or reversible change history.
	 *
	 * @param string $page Allowlisted admin page key.
	 * @return void
	 */
	private static function records( $page ) {
		$filters = self::filters();
		self::filter_form( $page, $filters );
		self::export_link( $page, $filters );
		if ( 'suggestions' === $page ) {
			echo '<p>' . esc_html__( 'Local relevance uses title (35%), category (25%), tags (15%), and content keyword (25%) overlap. Scores explain editorial relevance, not search rankings. Preview never writes content.', 'kreativ-link-audit-suggestions' ) . '</p>';
			echo '<p>' . esc_html__( 'Add link appends a new related-link paragraph for one eligible suggestion scoring at least 90. Review the source and destination first; you can undo the change from History if the post has not changed since.', 'kreativ-link-audit-suggestions' ) . '</p>';
		}
		$number = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data   = Records::query( $page, $filters, 20, ( $number - 1 ) * 20 );
		echo '<div class="kilm-table" role="region" tabindex="0" aria-label="' . esc_attr__( 'Scrollable link report', 'kreativ-link-audit-suggestions' ) . '"><table class="widefat striped"><caption class="screen-reader-text">' . esc_html( self::pages()[ $page ] ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Source → destination', 'kreativ-link-audit-suggestions' ) . '</th><th scope="col">' . esc_html__( 'Anchor and context', 'kreativ-link-audit-suggestions' ) . '</th><th scope="col">' . esc_html__( 'Details', 'kreativ-link-audit-suggestions' ) . '</th><th scope="col">' . esc_html__( 'Action', 'kreativ-link-audit-suggestions' ) . '</th></tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$row['source_title'] = self::post_label( $row['source_title'], $row['source_id'] );
			$row['target_title'] = self::post_label( $row['target_title'], $row['target_id'] );
			echo '<tr><th scope="row"><a href="' . esc_url( get_edit_post_link( $row['source_id'] ) ) . '">' . esc_html( $row['source_title'] ) . '</a><br>→ <a href="' . esc_url( get_permalink( $row['target_id'] ) ) . '">' . esc_html( $row['target_title'] ) . '</a></th><td><strong>' . esc_html( $row['anchor'] ) . '</strong>';
			if ( 'suggestions' === $page ) {
				echo '<p class="kilm-passage">' . esc_html( wp_trim_words( $row['passage'], 60 ) ) . '</p></td><td><strong>' . esc_html( $row['score'] ) . '/100</strong><p>' . esc_html( $row['reason'] ) . '</p></td><td>';
				if ( current_user_can( 'edit_post', $row['source_id'] ) && $row['insertable'] && hash_equals( $row['content_hash'], hash( 'sha256', get_post_field( 'post_content', $row['source_id'] ) ) ) ) {
					/* translators: 1: source post title, 2: destination post title. */
					echo '<button type="button" class="button" aria-label="' . esc_attr( sprintf( __( 'Preview insertion from %1$s to %2$s', 'kreativ-link-audit-suggestions' ), $row['source_title'], $row['target_title'] ) ) . '" data-preview data-source="' . esc_attr( $row['source_id'] ) . '" data-target="' . esc_attr( $row['target_id'] ) . '">' . esc_html__( 'Preview insertion', 'kreativ-link-audit-suggestions' ) . '</button>';
					if ( (float) $row['score'] >= 90 ) {
						/* translators: 1: source post title, 2: destination post title. */
						echo ' <button type="button" class="button button-primary" aria-label="' . esc_attr( sprintf( __( 'Add link from %1$s to %2$s now', 'kreativ-link-audit-suggestions' ), $row['source_title'], $row['target_title'] ) ) . '" data-add-link data-source="' . esc_attr( $row['source_id'] ) . '" data-target="' . esc_attr( $row['target_id'] ) . '">' . esc_html__( 'Add link', 'kreativ-link-audit-suggestions' ) . '</button>';
					}
				} else {
					echo '<span class="description">' . esc_html__( 'Manual review required. Edit the source or refresh the scan.', 'kreativ-link-audit-suggestions' ) . '</span>';
				}
			} else {
				$user = get_userdata( $row['user_id'] );
				echo '</td><td>' . esc_html( get_date_from_gmt( $row['created_at'] ) ) . '<br>' . esc_html( $user ? $user->display_name : __( 'Deleted user', 'kreativ-link-audit-suggestions' ) ) . '<br>' . esc_html( 'undone' === $row['status'] ? __( 'Undone', 'kreativ-link-audit-suggestions' ) : ( 'inserted' === $row['status'] ? __( 'Inserted', 'kreativ-link-audit-suggestions' ) : __( 'Needs review', 'kreativ-link-audit-suggestions' ) ) ) . '</td><td>';
				$patch = Content_Editor::undo_patch( get_post( $row['source_id'] ), $row );
				if ( current_user_can( 'edit_post', $row['source_id'] ) && 'inserted' === $row['status'] && ! is_wp_error( $patch ) ) {
					/* translators: 1: source post title, 2: destination post title. */
					echo '<button type="button" class="button" aria-label="' . esc_attr( sprintf( __( 'Undo link from %1$s to %2$s', 'kreativ-link-audit-suggestions' ), $row['source_title'], $row['target_title'] ) ) . '" data-undo="' . esc_attr( $row['operation_id'] ) . '">' . esc_html__( 'Undo link', 'kreativ-link-audit-suggestions' ) . '</button>';
				} elseif ( 'inserted' === $row['status'] ) {
					$reason = current_user_can( 'edit_post', $row['source_id'] ) ? $patch->get_error_message() : __( 'You do not have permission to edit this source post.', 'kreativ-link-audit-suggestions' );
					echo '<span class="description">' . esc_html( $reason ) . '</span>';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::pagination( $data['total'], $number );
	}

	/**
	 * Render incoming or outgoing links for one published post.
	 *
	 * @param int $id WordPress post ID.
	 * @return void
	 */
	private static function details( $id ) {
		global $wpdb;
		$post = get_post( $id );
		if ( ! Link_Index::eligible( $post ) ) {
			echo '<p>' . esc_html__( 'This published post is unavailable for analysis.', 'kreativ-link-audit-suggestions' ) . '</p>';
			return;
		}
		echo '<h2>' . esc_html( self::post_label( get_the_title( $post ), $id ) ) . '</h2><p><a href="' . esc_url( self::url( 'suggestions', array( 'target' => $id ) ) ) . '">' . esc_html__( 'Find incoming opportunities', 'kreativ-link-audit-suggestions' ) . '</a> | <a href="' . esc_url( self::url( 'suggestions', array( 'source' => $id ) ) ) . '">' . esc_html__( 'Find outgoing opportunities', 'kreativ-link-audit-suggestions' ) . '</a></p>';
		$direction = 'outgoing' === sanitize_key( wp_unslash( $_GET['direction'] ?? '' ) ) ? 'outgoing' : 'incoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<p><a class="button" href="' . esc_url(
			self::url(
				'explorer',
				array(
					'post_id'   => $id,
					'direction' => 'incoming',
				)
			)
		) . '">' . esc_html__( 'Incoming links', 'kreativ-link-audit-suggestions' ) . '</a> <a class="button" href="' . esc_url(
			self::url(
				'explorer',
				array(
					'post_id'   => $id,
					'direction' => 'outgoing',
				)
			)
		) . '">' . esc_html__( 'Outgoing links', 'kreativ-link-audit-suggestions' ) . '</a></p>';
		$table  = Link_Index::table( 'links' );
		$column = 'incoming' === $direction ? 'target_id' : 'source_id';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$where = $wpdb->prepare( "l.$column=%d", $id ) . ' AND ' . Link_Index::visibility_sql( 's' ) . ' AND ' . Link_Index::visibility_sql( 't' );
		if ( 'incoming' === $direction ) {
			$where .= ' AND l.source_id<>l.target_id';
		}
		$from = "$table l INNER JOIN {$wpdb->posts} s ON s.ID=l.source_id INNER JOIN {$wpdb->posts} t ON t.ID=l.target_id";
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $from WHERE $where" );
		$number = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT l.*,s.post_title AS source_title,t.post_title AS target_title FROM $from WHERE $where ORDER BY l.id LIMIT %d OFFSET %d", 20, ( $number - 1 ) * 20 ), ARRAY_A );
		echo '<h3>' . esc_html( 'incoming' === $direction ? __( 'Incoming links', 'kreativ-link-audit-suggestions' ) : __( 'Outgoing links (including self-links)', 'kreativ-link-audit-suggestions' ) ) . '</h3><div class="kilm-table" role="region" tabindex="0" aria-label="' . esc_attr__( 'Scrollable post links', 'kreativ-link-audit-suggestions' ) . '"><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Post link details', 'kreativ-link-audit-suggestions' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Source', 'kreativ-link-audit-suggestions' ) . '</th><th scope="col">' . esc_html__( 'Destination', 'kreativ-link-audit-suggestions' ) . '</th><th scope="col">' . esc_html__( 'Anchor', 'kreativ-link-audit-suggestions' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$row['source_title'] = self::post_label( $row['source_title'], $row['source_id'] );
			$row['target_title'] = self::post_label( $row['target_title'], $row['target_id'] );
			echo '<tr><th scope="row"><a href="' . esc_url( get_edit_post_link( $row['source_id'] ) ) . '">' . esc_html( $row['source_title'] ) . '</a></th><td><a href="' . esc_url( get_permalink( $row['target_id'] ) ) . '">' . esc_html( $row['target_title'] ) . '</a></td><td>' . esc_html( $row['anchor'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::pagination( $count, $number );
	}
}
