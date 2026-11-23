<?php
/**
 * Database installation and upgrades.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Database installation and upgrades.
 */
class Activator {
	/**
	 * Initialize site-local storage and scheduling.
	 *
	 * @return void
	 */
	public static function activate() {
		// Sites are provisioned lazily on first use, avoiding unbounded network activation.
		try {
			self::install();
		} catch ( \RuntimeException $error ) {
			wp_die(
				esc_html( $error->getMessage() ),
				esc_html__( 'Plugin activation failed', 'kreativ-link-audit-suggestions' ),
				array(
					'response'  => 500,
					'back_link' => true,
				)
			);
		}
		Plugin::schedule();
	}

	/**
	 * Apply idempotent, versioned custom-table migrations.
	 *
	 * @return void
	 * @throws \RuntimeException When the required schema could not be verified.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$prefix  = $wpdb->prefix . 'kreativ_ilm_';
		$sql     = array(
			"CREATE TABLE {$prefix}documents (
			post_id bigint(20) unsigned NOT NULL,
			generation varchar(36) NOT NULL DEFAULT '',
			content_hash char(64) NOT NULL,
			outgoing int unsigned NOT NULL DEFAULT 0,
			unique_targets int unsigned NOT NULL DEFAULT 0,
			self_links int unsigned NOT NULL DEFAULT 0,
			analyzed_at datetime NOT NULL,
			PRIMARY KEY  (post_id),
			KEY generation (generation)
		) ENGINE=InnoDB $charset;",
			"CREATE TABLE {$prefix}links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			url text NOT NULL,
			anchor text NOT NULL,
			generation varchar(36) NOT NULL,
			PRIMARY KEY  (id),
			KEY source_target (source_id,target_id),
			KEY target_source (target_id,source_id),
			KEY generation (generation)
		) ENGINE=InnoDB $charset;",
			"CREATE TABLE {$prefix}terms (
			post_id bigint(20) unsigned NOT NULL,
			kind varchar(12) NOT NULL,
			token varchar(100) NOT NULL,
			PRIMARY KEY  (post_id,kind,token),
			KEY candidate (kind,token,post_id)
		) ENGINE=InnoDB $charset;",
			"CREATE TABLE {$prefix}suggestions (
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			score decimal(5,2) NOT NULL,
			anchor varchar(250) NOT NULL,
			passage text NOT NULL,
			reason text NOT NULL,
			content_hash char(64) NOT NULL,
			insertable tinyint unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (source_id,target_id),
			KEY target_id (target_id),
			KEY score (score)
		) ENGINE=InnoDB $charset;",
			"CREATE TABLE {$prefix}history (
			operation_id varchar(36) NOT NULL,
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			anchor varchar(250) NOT NULL,
			status varchar(20) NOT NULL,
			before_hash char(64) NOT NULL,
			after_hash char(64) NOT NULL,
			original_text text NOT NULL,
			inserted_html text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (operation_id),
			KEY source_id (source_id),
			KEY target_id (target_id),
			KEY created_at (created_at)
		) ENGINE=InnoDB $charset;",
			"CREATE TABLE {$prefix}queue (
			post_id bigint(20) unsigned NOT NULL,
			queued_at datetime NOT NULL,
			needs_index tinyint unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (post_id),
			KEY pending (needs_index,post_id)
		) ENGINE=InnoDB $charset;",
		);
		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
		$required             = array(
			'documents'   => array( array( 'post_id', 'generation', 'content_hash', 'outgoing', 'unique_targets', 'self_links', 'analyzed_at' ), array( 'PRIMARY', 'generation' ) ),
			'links'       => array( array( 'id', 'source_id', 'target_id', 'url', 'anchor', 'generation' ), array( 'PRIMARY', 'source_target', 'target_source', 'generation' ) ),
			'terms'       => array( array( 'post_id', 'kind', 'token' ), array( 'PRIMARY', 'candidate' ) ),
			'suggestions' => array( array( 'source_id', 'target_id', 'score', 'anchor', 'passage', 'reason', 'content_hash', 'insertable' ), array( 'PRIMARY', 'target_id', 'score' ) ),
			'history'     => array( array( 'operation_id', 'source_id', 'target_id', 'user_id', 'anchor', 'status', 'before_hash', 'after_hash', 'original_text', 'inserted_html', 'created_at' ), array( 'PRIMARY', 'source_id', 'target_id', 'created_at' ) ),
			'queue'       => array( array( 'post_id', 'queued_at', 'needs_index' ), array( 'PRIMARY', 'pending' ) ),
		);
		$previous_suppression = $wpdb->suppress_errors( true );
		try {
			foreach ( $required as $suffix => $schema ) {
				$table = $prefix . $suffix;
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Trusted prefix and fixed schema suffixes.
				$columns = $wpdb->get_col( "SHOW COLUMNS FROM $table" );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Trusted prefix and fixed schema suffixes.
				$indexes = $wpdb->get_results( "SHOW INDEX FROM $table", ARRAY_A );
				if ( array_diff( $schema[0], $columns ) || array_diff( $schema[1], array_column( $indexes, 'Key_name' ) ) ) {
					delete_option( 'kreativ_ilm_db_version' );
					throw new \RuntimeException( esc_html__( 'Database setup could not complete. Check database availability and CREATE/ALTER permissions, then reactivate the plugin.', 'kreativ-link-audit-suggestions' ) );
				}
			}
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
		update_option( 'kreativ_ilm_db_version', KREATIV_ILM_VERSION, false );
		add_option( 'kreativ_ilm_settings', Settings::defaults(), '', false );
	}
}
