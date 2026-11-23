<?php
/** Native MySQL failure-injection tests. Only use a disposable test site. */
defined( 'ABSPATH' ) || exit;

use Kreativ\InternalLinks\Content_Editor;
use Kreativ\InternalLinks\Link_Index;
use Kreativ\InternalLinks\Settings;
use Kreativ\InternalLinks\Suggestion_Engine;
use Kreativ\InternalLinks\URL_Resolver;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! getenv( 'KREATIV_ILM_TEST_SITE' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) {
	exit( 'Use native MySQL, WP-CLI, and KREATIV_ILM_TEST_SITE=1 on a disposable site.' );
}

( static function () {
	global $wpdb;
	$passed = 0; $failed = 0;
	$check = static function ( $condition, $label ) use ( &$passed, &$failed ) {
		if ( $condition ) { ++$passed; WP_CLI::log( 'PASS ' . $label ); }
		else { ++$failed; WP_CLI::warning( 'FAIL ' . $label ); }
	};
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	update_option( 'kreativ_ilm_settings', Settings::defaults() );
	$history = Link_Index::table( 'history' );
	$documents = Link_Index::table( 'documents' );
	$links = Link_Index::table( 'links' );
	$native = $wpdb->get_row( 'SELECT VERSION() AS version,@@session.sql_mode AS sql_mode', ARRAY_A );
	WP_CLI::log( 'Native server: ' . wp_json_encode( $native ) );
	$wpdb->query( "SET SESSION sql_mode='STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'" );
	$target = wp_insert_post( array( 'post_title' => 'Native Typography Fonts', 'post_content' => '<p>Native typography fonts support readable layouts and creative design.</p>', 'post_status' => 'publish' ) );
	$original = '<!-- wp:paragraph --><p>Explore native typography fonts for readable layouts and creative design.</p><!-- /wp:paragraph -->';
	$source = wp_insert_post( array( 'post_title' => 'Native Typography Fonts Tutorial', 'post_content' => $original, 'post_status' => 'publish' ) );
	$refresh = static function () use ( $source, $target ) {
		Link_Index::scan_post( $target, 'native-test', new URL_Resolver() );
		Link_Index::scan_post( $source, 'native-test', new URL_Resolver() );
		Suggestion_Engine::generate( $source );
	};
	try {
		$refresh();
		$check( ! $wpdb->last_error && ! is_wp_error( Content_Editor::preview( $source, $target ) ), 'Strict SQL modes support indexing, candidate scoring, and previews' );
		foreach ( array( $history, $wpdb->posts ) as $table ) {
			$wpdb->query( "ALTER TABLE `$table` ENGINE=MyISAM" );
			try {
				$permission = Content_Editor::preview( $source, $target );
				$check( is_wp_error( $permission ) && 'storage' === $permission->get_error_code(), 'Nontransactional storage refuses editing: ' . ( $table === $history ? 'history' : 'posts' ) );
			} finally { $wpdb->query( "ALTER TABLE `$table` ENGINE=InnoDB" ); }
		}
		$stages = array(
			'begin' => static function ( $query ) { return 'START TRANSACTION' === $query; },
			'row-lock' => static function ( $query ) use ( $wpdb, $source ) { return false !== strpos( $query, "SELECT ID FROM {$wpdb->posts} WHERE ID=$source FOR UPDATE" ); },
			'history-update' => static function ( $query ) use ( $history ) { return 0 === strpos( $query, "UPDATE `$history`" ); },
			'commit' => static function ( $query ) { return 'COMMIT' === $query; },
		);
		foreach ( $stages as $stage => $matches ) {
			$refresh();
			$preview = Content_Editor::preview( $source, $target );
			if ( is_wp_error( $preview ) ) { WP_CLI::error( $preview->get_error_message() ); }
			$injected = false;
			$filter = static function ( $query ) use ( $matches, &$injected ) {
				if ( ! $injected && $matches( $query ) ) { $injected = true; return 'SELECT * FROM kreativ_ilm_intentionally_missing_fault_table'; }
				return $query;
			};
			$previous_suppression = $wpdb->suppress_errors( true );
			add_filter( 'query', $filter, 999 );
			try { $result = Content_Editor::insert( $preview['operation_id'] ); }
			finally { remove_filter( 'query', $filter, 999 ); $wpdb->suppress_errors( $previous_suppression ); }
			clean_post_cache( $source );
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $source ) );
			$record = $wpdb->get_var( $wpdb->prepare( "SELECT operation_id FROM $history WHERE operation_id=%s", $preview['operation_id'] ) );
			$check( $injected && is_wp_error( $result ) && $original === $stored && ! $record, 'Insertion fails closed and rolls back on ' . $stage . ' failure' );
			// Restore only these disposable fixtures if an assertion exposed a committed write.
			$wpdb->delete( $history, array( 'operation_id' => $preview['operation_id'] ) );
			wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $original ) ) );
			delete_transient( 'kreativ_ilm_preview_' . $preview['operation_id'] );
		}
		foreach ( $stages as $stage => $matches ) {
			$refresh();
			$preview = Content_Editor::preview( $source, $target );
			if ( is_wp_error( $preview ) ) { WP_CLI::error( $preview->get_error_message() ); }
			$insert = Content_Editor::insert( $preview['operation_id'] );
			if ( is_wp_error( $insert ) ) { WP_CLI::error( $insert->get_error_message() ); }
			$inserted_content = get_post_field( 'post_content', $source );
			$injected = false;
			$filter = static function ( $query ) use ( $matches, &$injected ) {
				if ( ! $injected && $matches( $query ) ) { $injected = true; return 'SELECT * FROM kreativ_ilm_intentionally_missing_fault_table'; }
				return $query;
			};
			$previous_suppression = $wpdb->suppress_errors( true ); add_filter( 'query', $filter, 999 );
			try { $result = Content_Editor::undo( $preview['operation_id'] ); }
			finally { remove_filter( 'query', $filter, 999 ); $wpdb->suppress_errors( $previous_suppression ); }
			clean_post_cache( $source );
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $source ) );
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $history WHERE operation_id=%s", $preview['operation_id'] ) );
			$check( $injected && is_wp_error( $result ) && $inserted_content === $stored && 'inserted' === $status, 'Undo fails closed and preserves the link on ' . $stage . ' failure' );
			$wpdb->query( 'ROLLBACK' );
			$wpdb->delete( $history, array( 'operation_id' => $preview['operation_id'] ) );
			wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $original ) ) );
		}
		$linked_content = '<p><a href="' . esc_url( get_permalink( $target ) ) . '">Native target</a></p>';
		wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $linked_content ) ) );
		Link_Index::scan_post( $source, 'native-before', new URL_Resolver() );
		wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $original ) ) );
		foreach ( array( 'START TRANSACTION', 'COMMIT' ) as $statement ) {
			$injected = false;
			$filter = static function ( $query ) use ( $statement, &$injected ) {
				if ( ! $injected && $query === $statement ) { $injected = true; return 'SELECT * FROM kreativ_ilm_intentionally_missing_fault_table'; }
				return $query;
			};
			$previous_suppression = $wpdb->suppress_errors( true ); add_filter( 'query', $filter, 999 ); $error = null;
			try { Link_Index::scan_post( $source, 'native-after', new URL_Resolver() ); } catch ( Throwable $caught ) { $error = $caught; }
			finally { remove_filter( 'query', $filter, 999 ); $wpdb->suppress_errors( $previous_suppression ); }
			$generation = $wpdb->get_var( $wpdb->prepare( "SELECT generation FROM $documents WHERE post_id=%d", $source ) );
			$edges = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $links WHERE source_id=%d", $source ) );
			$check( $injected && $error && 'native-before' === $generation && 1 === $edges, 'Graph replacement preserves the old index on ' . $statement . ' failure' );
			wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $linked_content ) ) );
			Link_Index::scan_post( $source, 'native-before', new URL_Resolver() );
			wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $original ) ) );
		}
	} finally {
		foreach ( array( $history, $wpdb->posts ) as $table ) { $wpdb->query( "ALTER TABLE `$table` ENGINE=InnoDB" ); }
		wp_delete_post( $source, true ); wp_delete_post( $target, true );
		Link_Index::remove( $source ); Link_Index::remove( $target );
	}
	WP_CLI::log( sprintf( 'RESULT %d native database checks passed; %d failed', $passed, $failed ) );
	if ( $failed ) { WP_CLI::halt( 1 ); }
} )();
