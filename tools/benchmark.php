<?php
/** Reproducible bounded-scan benchmark; use a disposable WordPress site only. */
defined( 'ABSPATH' ) || exit;

use Kreativ\InternalLinks\Link_Index;
use Kreativ\InternalLinks\Scanner;
use Kreativ\InternalLinks\Settings;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! getenv( 'KREATIV_ILM_TEST_SITE' ) ) { exit( 'Set KREATIV_ILM_TEST_SITE=1 and use WP-CLI on a disposable site.' ); }

( static function () {
	global $wpdb;
	$count = max( 10, min( 10000, (int) ( getenv( 'KREATIV_ILM_FIXTURES' ) ?: 1000 ) ) );
	$settings = Settings::defaults();
	update_option( 'kreativ_ilm_settings', $settings );
	Scanner::control( 'cancel' );
	$topics = array( 'Typography', 'Botanical', 'Architecture', 'Photography', 'Watercolor', 'Branding', 'Editorial', 'Ceramics', 'Animation', 'Landscape', 'Fashion', 'Geometric', 'Interface', 'Packaging', 'Sculpture', 'Calligraphy', 'Abstract', 'Furniture', 'Textile', 'Industrial' );
	$fixture_time = microtime( true );
	$slow_queries = array();
	$slow_batches = array();
	$last_query = null;
	$profile = null;
	if ( getenv( 'KREATIV_ILM_PROFILE' ) ) {
		$profile = static function ( $query ) use ( &$last_query, &$slow_queries ) {
			$now = microtime( true );
			if ( $last_query && $now - $last_query['started'] > 1 ) {
				$slow_queries[] = array( 'seconds_until_next_query' => round( $now - $last_query['started'], 3 ), 'query_prefix' => $last_query['query'] );
				usort( $slow_queries, static function ( $a, $b ) { return $b['seconds_until_next_query'] <=> $a['seconds_until_next_query']; } );
				$slow_queries = array_slice( $slow_queries, 0, 10 );
			}
			$last_query = array( 'started' => $now, 'query' => substr( $query, 0, 250 ) );
			return $query;
		};
		add_filter( 'query', $profile, 999 );
	}
	$previous = 0;
	$create_count = getenv( 'KREATIV_ILM_REUSE_FIXTURES' ) ? 0 : $count;
	for ( $i = 0; $i < $create_count; ++$i ) {
		$topic = $topics[ $i % count( $topics ) ];
		$content = '<!-- wp:paragraph --><p>Explore ' . strtolower( $topic ) . ' design guide principles for creative projects, visual composition, practical techniques, and accessible layouts. This tutorial covers thoughtful planning and useful examples.</p><!-- /wp:paragraph -->';
		if ( $previous && 0 !== $i % 10 ) { $content .= '<!-- wp:paragraph --><p>Continue with <a href="' . esc_url( get_permalink( $previous ) ) . '">the related design lesson</a>.</p><!-- /wp:paragraph -->'; }
		$id = wp_insert_post( wp_slash( array( 'post_title' => $topic . ' Design Guide ' . $i, 'post_content' => $content, 'post_type' => 'post', 'post_status' => 'publish', 'meta_input' => array( '_kreativ_ilm_fixture' => 1 ) ) ), true );
		if ( is_wp_error( $id ) ) { WP_CLI::error( $id->get_error_message() ); }
		$previous = $id;
		if ( 0 === $i % 100 ) { wp_cache_flush_runtime(); }
	}
	WP_CLI::log( sprintf( 'Created %d fixtures in %.2fs', $create_count, microtime( true ) - $fixture_time ) );
	$start = microtime( true ); $batches = 0; $max_batch = 0; $phase_times = array();
	Scanner::control( 'start' );
	do {
		$phase = Scanner::status()['phase'];
		$batch_start = microtime( true );
		$state = Scanner::step();
		$duration = microtime( true ) - $batch_start;
		$phase_times[ $phase ] = ( $phase_times[ $phase ] ?? 0 ) + $duration;
		$max_batch = max( $max_batch, $duration );
		if ( $duration > 2 && count( $slow_batches ) < 10 ) { $slow_batches[] = array( 'phase' => $phase, 'seconds' => round( $duration, 3 ), 'cursor_after' => $state['cursor'] ); }
		++$batches;
		wp_cache_flush_runtime();
		if ( 0 === $batches % 40 ) { WP_CLI::log( sprintf( '%s: %d/%d; %.1fs elapsed', $state['phase'], $state['processed'], $state['total'], microtime( true ) - $start ) ); }
		if ( 'error' === $state['status'] ) { WP_CLI::error( $state['error'] ); }
	} while ( 'running' === $state['status'] );
	$report_start = microtime( true );
	$report = Link_Index::report( array( 'kind' => 'orphaned' ) );
	$result = array( 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'database' => $wpdb->db_server_info(), 'created_fixtures' => $create_count, 'analyzed_posts' => Scanner::status()['total'], 'scan_seconds' => round( microtime( true ) - $start, 3 ), 'batches' => $batches, 'max_batch_seconds' => round( $max_batch, 3 ), 'phase_seconds' => $phase_times, 'peak_process_memory_mb' => round( memory_get_peak_usage( true ) / 1048576, 2 ), 'orphan_report_seconds' => round( microtime( true ) - $report_start, 3 ), 'orphans' => $report['total'] );
	if ( $profile ) { remove_filter( 'query', $profile, 999 ); $result['slow_query_gaps'] = $slow_queries; $result['slow_batches'] = $slow_batches; }
	WP_CLI::log( wp_json_encode( $result, JSON_PRETTY_PRINT ) );
} )();
