<?php
/** Seed labelled browser-review content in an explicitly disposable site. */
defined( 'ABSPATH' ) || exit;

use Kreativ\InternalLinks\Content_Editor;
use Kreativ\InternalLinks\Link_Index;
use Kreativ\InternalLinks\Scanner;
use Kreativ\InternalLinks\Settings;
use Kreativ\InternalLinks\Suggestion_Engine;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! getenv( 'KREATIV_ILM_TEST_SITE' ) ) { exit( 'Use a disposable site with KREATIV_ILM_TEST_SITE=1.' ); }
( static function () {
	global $wpdb;
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	Scanner::control( 'cancel' );
	do {
		$old = get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => 100, 'fields' => 'ids', 'meta_key' => '_kreativ_ilm_review_fixture', 'meta_value' => 1 ) );
		foreach ( $old as $id ) {
			wp_delete_post( $id, true ); Link_Index::remove( $id );
			$wpdb->delete( Link_Index::table( 'history' ), array( 'source_id' => $id ) );
		}
	} while ( $old );
	$settings = Settings::defaults(); $settings['batch_size'] = 2; update_option( 'kreativ_ilm_settings', $settings );
	$make = static function ( $title, $content ) { return wp_insert_post( wp_slash( array( 'post_title' => $title, 'post_content' => $content, 'post_status' => 'publish', 'meta_input' => array( '_kreativ_ilm_review_fixture' => 1 ) ) ) ); };
	$target = $make( 'Accessible Typography Fonts', '<p>Accessible typography fonts improve readable layouts and design.</p>' );
	$body = '<!-- wp:paragraph --><p>Explore accessible typography fonts for readable layouts and design.</p><!-- /wp:paragraph -->';
	$source = $make( 'Accessible Typography Fonts Tutorial', $body );
	$quick_source = $make( 'Accessible Typography Fonts Guide', $body );
	$history_source = $make( 'Accessible Typography Fonts Examples', $body );
	$untitled = $make( '', '<p>An untitled article for report accessibility.</p>' );
	$xss = $make( 'Safe title', '<p>Report escaping fixture.</p>' );
	$wpdb->update( $wpdb->posts, array( 'post_title' => 'Review <img src=x onerror="window.kilmReviewXss=1">' ), array( 'ID' => $xss ) ); clean_post_cache( $xss );
	$csv = $make( '=HYPERLINK("https://example.test","fixture")', '<p>Spreadsheet formula fixture.</p>' );
	for ( $i = 0; $i < 30; ++$i ) { $make( 'Review article ' . $i, '<p>General editorial reference for independent content audits.</p>' ); }
	Scanner::control( 'cancel' ); Scanner::control( 'start' );
	for ( $i = 0; $i < 200 && 'running' === Scanner::status()['status']; ++$i ) { Scanner::step(); }
	if ( 'completed' !== Scanner::status()['status'] ) { WP_CLI::error( wp_json_encode( Scanner::status() ) ); }
	Suggestion_Engine::generate( $history_source );
	$preview = Content_Editor::preview( $history_source, $target );
	if ( is_wp_error( $preview ) ) { WP_CLI::error( $preview->get_error_message() ); }
	$result = Content_Editor::insert( $preview['operation_id'] );
	if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
	Suggestion_Engine::generate( $source );
	Suggestion_Engine::generate( $quick_source );
	$wpdb->update( Link_Index::table( 'suggestions' ), array( 'score' => 95 ), array( 'source_id' => $quick_source, 'target_id' => $target ) );
	echo wp_json_encode( array( 'source' => $source, 'quick_source' => $quick_source, 'target' => $target, 'history_source' => $history_source, 'history_operation' => $preview['operation_id'], 'untitled' => $untitled, 'xss' => $xss, 'csv' => $csv ) );
} )();
