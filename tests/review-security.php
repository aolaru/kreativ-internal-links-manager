<?php
/** Security/content-integrity regressions; use only a disposable WordPress site. */
defined( 'ABSPATH' ) || exit;

use Kreativ\InternalLinks\Admin;
use Kreativ\InternalLinks\Activator;
use Kreativ\InternalLinks\Content_Editor;
use Kreativ\InternalLinks\Content_Parser;
use Kreativ\InternalLinks\Export;
use Kreativ\InternalLinks\Link_Index;
use Kreativ\InternalLinks\Records;
use Kreativ\InternalLinks\Plugin;
use Kreativ\InternalLinks\Settings;
use Kreativ\InternalLinks\Suggestion_Engine;
use Kreativ\InternalLinks\URL_Resolver;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! getenv( 'KREATIV_ILM_TEST_SITE' ) ) { exit( 'Use a disposable test site and KREATIV_ILM_TEST_SITE=1.' ); }

( static function () {
	global $wpdb;
	$passed = 0;
	$check = static function ( $condition, $label ) use ( &$passed ) {
		if ( ! $condition ) { WP_CLI::error( 'FAIL ' . $label ); }
		++$passed; WP_CLI::log( 'PASS ' . $label );
	};
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	wp_set_current_user( $admin );
	$saved_settings = Settings::get(); update_option( 'kreativ_ilm_settings', Settings::defaults() );
	$target = wp_insert_post( array( 'post_title' => 'Secure Typography Fonts', 'post_content' => '<p>Secure typography fonts for readable design layouts.</p>', 'post_status' => 'publish' ) );
	$original = '<p>Explore secure typography fonts for readable design layouts.</p>';
	$source = wp_insert_post( array( 'post_title' => 'Secure Typography Fonts Tutorial', 'post_content' => $original, 'post_status' => 'publish' ) );
	$users = array();
	$role = 'kreativ_ilm_review_manager';
	$history = Link_Index::table( 'history' );
	$refresh = static function () use ( $source, $target ) {
		Link_Index::scan_post( $target, 'review-test', new URL_Resolver() );
		Link_Index::scan_post( $source, 'review-test', new URL_Resolver() );
		Suggestion_Engine::generate( $source );
	};
	try {
		foreach ( array(
			array( '<p>&copy; fonts catalogue</p>', 'copy; fonts', false, 'Named reference cannot be split' ),
			array( '<p>&copy fonts catalogue</p>', 'copy fonts', false, 'Semicolonless reference cannot be split' ),
			array( '<p>&#x66;onts catalogue</p>', 'x66;onts catalogue', false, 'Hexadecimal reference cannot be split' ),
			array( '<p>&#123; fonts catalogue</p>', '123; fonts', false, 'Numeric reference cannot be split' ),
			array( '<p>plain &amp; fonts catalogue</p>', 'plain &amp; fonts', false, 'Phrase crossing a reference requires manual review' ),
			array( '<p>fonts fonts fonts</p>', 'fonts fonts', false, 'Overlapping duplicate phrases are ambiguous' ),
			array( '<p>design design design</p>', 'design design', false, 'Overlapping duplicate anchors are refused' ),
			array( '<p>Rock & roll typography.</p>', 'roll typography', true, 'Ordinary ampersands do not block nearby text' ),
			array( '<p>&copy; fonts. A copy; fonts example.</p>', 'copy; fonts', true, 'Eligible phrase remains usable outside a reference' ),
			array( '<p>tipografie românească pentru design</p>', 'tipografie românească', true, 'Unicode phrase offsets remain valid' ),
		) as $case ) {
			$post = clone get_post( $source ); $post->post_content = $case[0];
			$result = Content_Parser::locate( $post, $case[1] );
			$check( $case[2] === ! is_wp_error( $result ), $case[3] );
		}
		$post = clone get_post( $source ); $post->post_content = "<p>secure typography fonts\xff</p>";
		$check( is_wp_error( Content_Parser::locate( $post, 'secure typography fonts' ) ), 'Invalid UTF-8 fails closed without a text patch' );
		$post->post_content = '<!-- wp:group --><div><p>Safe text</p></div>';
		$check( is_wp_error( Content_Parser::locations( $post ) ), 'Unclosed block comments cannot be used for automatic insertion' );
		foreach ( array( '=SUM(1)', '+SUM(1)', '-SUM(1)', '@SUM(1)', "\t=SUM(1)", "\r=SUM(1)", "\n=SUM(1)", "\xef\xbb\xbf=SUM(1)", "  =SUM(1)", "=SUM(1)\xff" ) as $value ) {
			$safe = Export::safe_cell( $value );
			$check( '' === $safe || "'" === $safe[0], 'CSV formula prefix is neutralized: ' . bin2hex( substr( $value, 0, 4 ) ) );
		}
		$no_phrase = '<p>Readable design layouts for independent publishers.</p>';
		wp_update_post( array( 'ID' => $source, 'post_content' => $no_phrase ) ); $refresh();
		$no_phrase_suggestion = Records::query( 'suggestions', array( 'source' => $source, 'target' => $target ) );
		$check( 1 === $no_phrase_suggestion['total'] && ! is_wp_error( Content_Editor::preview( $source, $target ) ), 'Supported content is eligible without a matching phrase' );
		wp_update_post( array( 'ID' => $source, 'post_content' => $original ) );
		$refresh(); $preview = Content_Editor::preview( $source, $target );
		$check( ! is_wp_error( $preview ), 'Authorized preview is available' );
		$suggestions = Link_Index::table( 'suggestions' );
		$wpdb->update( $suggestions, array( 'score' => 89, 'insertable' => 1 ), array( 'source_id' => $source, 'target_id' => $target ) );
		$check( 0 === Records::query( 'suggestions', array( 'source' => $source, 'target' => $target, 'quick' => '1' ) )['total'], 'High-score filter excludes lower scores' );
		$check( is_wp_error( Content_Editor::insert_high_score( $source, $target ) ) && $original === get_post_field( 'post_content', $source ), 'One-click insertion rejects a score below 90' );
		$wpdb->update( $suggestions, array( 'score' => 95, 'insertable' => 0 ), array( 'source_id' => $source, 'target_id' => $target ) );
		$check( is_wp_error( Content_Editor::insert_high_score( $source, $target ) ), 'One-click insertion rejects manual-review suggestions' );
		$wpdb->update( $suggestions, array( 'score' => 95, 'insertable' => 1 ), array( 'source_id' => $source, 'target_id' => $target ) );
		$check( 1 === Records::query( 'suggestions', array( 'source' => $source, 'target' => $target, 'quick' => '1' ) )['total'], 'High-score filter includes insertable matches' );
		$quick = Content_Editor::insert_high_score( $source, $target );
		$check( ! is_wp_error( $quick ) && false !== strpos( get_post_field( 'post_content', $source ), 'data-kreativ-ilm=' ), 'Eligible high-scoring suggestion inserts a link' );
		$quick_content = get_post_field( 'post_content', $source );
		$check( 0 === strpos( $quick_content, $original ) && false !== strpos( substr( $quick_content, strlen( $original ) ), '<p>You might also like <a ' ), 'One-click insertion appends new text and leaves original content unchanged' );
		$record = $wpdb->get_row( $wpdb->prepare( "SELECT operation_id FROM $history WHERE source_id=%d AND target_id=%d ORDER BY created_at DESC LIMIT 1", $source, $target ), ARRAY_A );
		$check( $record && ! is_wp_error( Content_Editor::undo( $record['operation_id'] ) ) && $original === get_post_field( 'post_content', $source ), 'One-click insertion is reversible through history' );
		$refresh();
		$wpdb->update( $suggestions, array( 'score' => 95, 'insertable' => 1 ), array( 'source_id' => $source, 'target_id' => $target ) );
		wp_update_post( array( 'ID' => $source, 'post_content' => $original . ' Changed.' ) );
		$check( is_wp_error( Content_Editor::insert_high_score( $source, $target ) ), 'One-click insertion rejects stale content' );
		wp_update_post( array( 'ID' => $source, 'post_content' => $original ) ); $refresh();
		$unicode = '<p>' . str_repeat( '漢', 61 ) . ' explore secure typography fonts ' . str_repeat( '漢', 61 ) . '</p>';
		wp_update_post( array( 'ID' => $source, 'post_content' => $unicode ) ); $refresh();
		$unicode_preview = Content_Editor::preview( $source, $target );
		$check( ! is_wp_error( $unicode_preview ) && 1 === preg_match( '//u', $unicode_preview['before'] ) && 1 === preg_match( '//u', $unicode_preview['after'] ), 'Preview snippets preserve complete UTF-8 characters at both edges' );
		wp_update_post( array( 'ID' => $source, 'post_content' => $original ) ); $refresh();
		$preview = Content_Editor::preview( $source, $target );
		$other = wp_create_user( 'kilm-other-' . wp_rand( 1000, 9999 ), wp_generate_password(), 'other-' . wp_rand( 1000, 9999 ) . '@example.test' ); $users[] = $other;
		( new WP_User( $other ) )->set_role( 'administrator' ); wp_set_current_user( $other );
		$check( is_wp_error( Content_Editor::insert( $preview['operation_id'] ) ) && get_post_field( 'post_content', $source ) === $original, 'Another administrator cannot use a user-bound preview' );
		wp_set_current_user( $admin );
		update_post_meta( $source, '_elementor_edit_mode', 'builder' );
		$check( is_wp_error( Content_Editor::insert( $preview['operation_id'] ) ) && get_post_field( 'post_content', $source ) === $original, 'Builder metadata changed after preview prevents insertion' );
		delete_post_meta( $source, '_elementor_edit_mode' );
		wp_update_post( array( 'ID' => $target, 'post_status' => 'draft' ) );
		$check( is_wp_error( Content_Editor::insert( $preview['operation_id'] ) ), 'Unpublished destination invalidates insertion' );
		$check( 0 === Records::query( 'suggestions', array( 'target' => $target ) )['total'], 'Unpublished destinations are absent from suggestion reports' );
		wp_update_post( array( 'ID' => $target, 'post_status' => 'publish' ) ); $refresh();
		$preview = Content_Editor::preview( $source, $target );
		add_role( $role, 'Review manager without post editing', array( 'read' => true, 'manage_options' => true ) );
		$manager = wp_create_user( 'kilm-manager-' . wp_rand( 1000, 9999 ), wp_generate_password(), 'manager-' . wp_rand( 1000, 9999 ) . '@example.test' ); $users[] = $manager;
		( new WP_User( $manager ) )->set_role( $role );
		$wpdb->update( $suggestions, array( 'score' => 95, 'insertable' => 1 ), array( 'source_id' => $source, 'target_id' => $target ) );
		wp_set_current_user( $manager );
		$check( current_user_can( 'manage_options' ) && ! current_user_can( 'edit_post', $source ), 'Fixture role distinguishes site management from post editing' );
		$check( is_wp_error( Content_Editor::preview( $source, $target ) ), 'Site-management capability alone cannot preview an edit' );
		$check( is_wp_error( Content_Editor::insert_high_score( $source, $target ) ), 'Site-management capability alone cannot insert a link' );
		wp_set_current_user( $admin ); $insert = Content_Editor::insert( $preview['operation_id'] );
		$check( ! is_wp_error( $insert ), 'Authorized source editing still succeeds' );
		wp_set_current_user( $manager );
		$check( is_wp_error( Content_Editor::undo( $preview['operation_id'] ) ), 'Site-management capability alone cannot undo content' );
		$_GET = array( 'page' => 'kreativ-ilm-history' ); ob_start(); Admin::render(); $html = ob_get_clean();
		$check( false === strpos( $html, 'data-undo=' ) && false !== strpos( $html, 'You do not have permission' ), 'History renders permission-aware actions without errors' );
		wp_set_current_user( $admin );
		$check( ! is_wp_error( Content_Editor::undo( $preview['operation_id'] ) ) && $original === get_post_field( 'post_content', $source ), 'Authorized undo preserves the exact source content' );
		$refresh(); wp_update_post( array( 'ID' => $source, 'post_status' => 'draft' ) );
		$check( 0 === Link_Index::report( array( 'search' => 'Secure Typography Fonts Tutorial' ) )['total'] && 0 === Records::query( 'suggestions', array( 'source' => $source ) )['total'], 'Live report checks hide unpublished sources and stale suggestions' );
		$terms = Link_Index::table( 'terms' );
		$wpdb->query( "DROP TABLE $terms" );
		$create_failed = false;
		$filter = static function ( $query ) use ( $terms, &$create_failed ) {
			if ( 0 === strpos( $query, "CREATE TABLE $terms" ) ) { $create_failed = true; return 'SELECT * FROM kreativ_ilm_intentionally_missing_schema_table'; }
			return $query;
		};
		$previous_suppression = $wpdb->suppress_errors( true ); add_filter( 'query', $filter, 999 ); $error = null;
		try {
			try { Activator::install(); } catch ( RuntimeException $caught ) { $error = $caught; }
			$check( $create_failed && $error && ! get_option( 'kreativ_ilm_db_version' ), 'Failed schema creation is not marked as installed' );
			ob_start(); Plugin::boot(); $output = ob_get_clean();
			$check( '' === $output, 'Failed schema setup does not expose database errors on the front end' );
		} finally { remove_filter( 'query', $filter, 999 ); $wpdb->suppress_errors( $previous_suppression ); Activator::install(); }
		$check( KREATIV_ILM_VERSION === get_option( 'kreativ_ilm_db_version' ), 'Schema setup recovers after the database failure is resolved' );
	} finally {
		wp_set_current_user( $admin ); require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $users as $id ) { wp_delete_user( $id ); } remove_role( $role );
		wp_delete_post( $source, true ); wp_delete_post( $target, true );
		Link_Index::remove( $source ); Link_Index::remove( $target );
		$wpdb->delete( $history, array( 'source_id' => $source ) );
		update_option( 'kreativ_ilm_settings', $saved_settings );
	}
	WP_CLI::log( sprintf( 'RESULT %d review security checks passed', $passed ) );
} )();
