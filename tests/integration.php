<?php
/** Run with wp eval-file tests/integration.php on a DISPOSABLE WordPress site. */
defined( 'ABSPATH' ) || exit;
use Kreativ\InternalLinks\Activator;
use Kreativ\InternalLinks\Admin;
use Kreativ\InternalLinks\Content_Editor;
use Kreativ\InternalLinks\Content_Parser;
use Kreativ\InternalLinks\Export;
use Kreativ\InternalLinks\Link_Index;
use Kreativ\InternalLinks\Lock;
use Kreativ\InternalLinks\Plugin;
use Kreativ\InternalLinks\Scanner;
use Kreativ\InternalLinks\Settings;
use Kreativ\InternalLinks\Suggestion_Engine;
use Kreativ\InternalLinks\URL_Resolver;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 'Use WP-CLI on a disposable site.' ); }
if ( ! getenv( 'KREATIV_ILM_TEST_SITE' ) ) { WP_CLI::error( 'Set KREATIV_ILM_TEST_SITE=1. This suite deletes published test-site posts and plugin analysis.' ); }

global $wpdb, $wp_rewrite;
$passed = 0;
$failed = 0;
$check = static function ( $condition, $label ) use ( &$passed, &$failed ) {
	if ( $condition ) { ++$passed; WP_CLI::log( 'PASS ' . $label ); }
	else { ++$failed; WP_CLI::warning( 'FAIL ' . $label ); }
};
$make = static function ( $title, $content = '', $type = 'post', $status = 'publish' ) {
	$id = wp_insert_post( wp_slash( array( 'post_title' => $title, 'post_content' => $content, 'post_status' => $status, 'post_type' => $type ) ), true );
	if ( is_wp_error( $id ) ) { WP_CLI::error( $id->get_error_message() ); }
	return $id;
};
$finish = static function () {
	for ( $i = 0; $i < 200; ++$i ) {
		$state = Scanner::step();
		if ( 'running' !== $state['status'] ) { return $state; }
	}
	throw new RuntimeException( 'Scan did not finish.' );
};

wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
Activator::install();
foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { wp_delete_post( $id, true ); }
foreach ( array( 'documents', 'links', 'terms', 'suggestions', 'queue', 'history' ) as $name ) { $wpdb->query( 'DELETE FROM ' . Link_Index::table( $name ) ); }
delete_option( 'kreativ_ilm_scan' );
update_option( 'kreativ_ilm_settings', Settings::defaults() );
Activator::install(); Activator::install();
$check( ! $wpdb->last_error, 'Idempotent schema installation' );
Scanner::control( 'start' );
$check( 'completed' === $finish()['status'] && 0 === Link_Index::report()['total'], 'Empty installation scan' );

update_option( 'permalink_structure', '/%postname%/' );
$wp_rewrite->init();
$wp_rewrite->flush_rules( false );
$target = $make( 'Modern Sans Serif Fonts', '<p>Modern sans serif fonts make readable typography and design layouts.</p>' );
$source_content = '<!-- wp:paragraph {"className":"editorial"} --><p class="editorial">Explore modern sans serif fonts for readable typography and design layouts.</p><!-- /wp:paragraph -->';
$source = $make( 'Sans Serif Fonts for Design', $source_content );
$orphan = $make( 'Isolated Gardening Advice', '<p>Tomatoes and compost improve vegetable harvests.</p>' );
$draft = $make( 'Unpublished Content', '<p>Hidden article.</p>', 'post', 'draft' );
$category = term_exists( 'Typography', 'category' );
if ( ! $category ) { $category = wp_insert_term( 'Typography', 'category' ); }
wp_set_post_categories( $source, array( $category['term_id'] ) ); wp_set_post_categories( $target, array( $category['term_id'] ) );
wp_set_post_tags( $source, 'fonts, design' ); wp_set_post_tags( $target, 'fonts, design' );
$target_path = wp_parse_url( get_permalink( $target ), PHP_URL_PATH );
$linked = $make( 'Link Samples', '<p><a href="' . get_permalink( $target ) . '">First anchor</a> <a href="' . $target_path . '">Second anchor</a></p>' );
wp_update_post( wp_slash( array( 'ID' => $linked, 'post_content' => get_post_field( 'post_content', $linked ) . '<p><a href="' . get_permalink( $linked ) . '">Self</a><a href="https://kilm.test.evil.example/modern-sans-serif-fonts/">External</a><a href="' . get_permalink( $draft ) . '">Draft</a></p><pre><a href="' . get_permalink( $orphan ) . '">Example</a></pre>' ) ) );
for ( $i = 0; $i < 6; ++$i ) { $make( 'Fixture ' . $i, '<p>Unrelated example number ' . $i . '.</p>' ); }
$resolver = new URL_Resolver();
$slug = get_post_field( 'post_name', $target );
$check( $target === $resolver->resolve( get_permalink( $target ), $source ), 'Canonical URL' );
$check( $target === $resolver->resolve( rtrim( set_url_scheme( get_permalink( $target ), 'https' ), '/' ), $source ), 'HTTPS and trailing slash variations' );
$check( $target === $resolver->resolve( $target_path, $source ), 'Root-relative URL (including configured subdirectory)' );
$check( $target === $resolver->resolve( '../' . $slug . '/', $source ), 'Document-relative URL' );
$check( 0 === $resolver->resolve( 'https://kilm.test.evil.example/' . $slug ), 'Similar external host rejected' );
$check( 0 === $resolver->resolve( 'https://evil.example@kilm.test/' . $slug ), 'Userinfo rejected' );
$check( 0 === $resolver->resolve( 'javascript:alert(1)' ), 'Non-HTTP schemes rejected' );
$check( 0 === $resolver->resolve( '/%2f' . $slug ), 'Encoded separators not merged' );
$check( 0 === $resolver->resolve( get_permalink( $draft ) ), 'Draft targets not indexed' );
$check( $target === $resolver->resolve( home_url( '/?p=' . $target ), $source ), 'Plain query permalink resolves at the site root' );
$check( $target === $resolver->resolve( '?p=' . $target, $source ), 'Query-relative permalink resolves' );
$check( $target === $resolver->resolve( preg_replace( '~^https?:~', '', get_permalink( $target ) ), $source ), 'Protocol-relative permalink resolves' );
$check( $source === $resolver->resolve( '#section', $source ), 'Fragment-only anchors count as self-links' );
$check( 0 === $resolver->resolve( str_replace( '/' . $slug . '/', '//' . $slug . '/', get_permalink( $target ) ), $source ), 'Repeated path separators are not merged' );
$different_port_url = 'http://' . wp_parse_url( home_url(), PHP_URL_HOST ) . ':65534' . $target_path;
$check( 0 === $resolver->resolve( $different_port_url, $source ), 'Different services on the same hostname are excluded' );
$check( 1 === count( Content_Parser::links( '<script>var x=1;</script><style>.x{color:red}</style><textarea>example</textarea><p><a href="/visible/">Visible</a></p>' ) ), 'Scanner resumes after raw-text elements' );
$check( 1 === count( Content_Parser::links( '<pre><code><a href="/example/">Code</a></code></pre><p><a href="/visible/">Visible</a></p>' ) ), 'Scanner resumes after nested preformatted elements' );

$settings = Settings::get(); $settings['batch_size'] = 2; update_option( 'kreativ_ilm_settings', $settings );
$check( ! is_wp_error( Scanner::control( 'start' ) ), 'Start scan' );
$check( is_wp_error( Scanner::control( 'start' ) ), 'Duplicate concurrent scan rejected' );
$first = Scanner::step();
$check( 2 === $first['processed'] && 'running' === $first['status'], 'Bounded batch size' );
Scanner::control( 'pause' );
$check( 'paused' === Scanner::step()['status'] && $first['cursor'] === Scanner::status()['cursor'], 'Pause preserves checkpoint' );
Scanner::control( 'resume' );
$check( 'completed' === $finish()['status'], 'Interrupted scan resumes to completion' );
$reports = Link_Index::report( array(), 100 );
$by_id = array_column( $reports['rows'], null, 'post_id' );
$check( 10 === $reports['total'], 'Ten published posts analyzed' );
$check( 2 === (int) $by_id[ $target ]['incoming'], 'Multiple incoming links counted individually' );
$check( 2 === (int) $by_id[ $linked ]['outgoing'] && 1 === (int) $by_id[ $linked ]['unique_targets'] && 1 === (int) $by_id[ $linked ]['self_links'], 'Outgoing, unique destinations, and self-links separated' );
$check( in_array( $orphan, array_map( 'intval', array_column( Link_Index::report( array( 'kind' => 'orphaned' ), 100 )['rows'], 'post_id' ) ), true ), 'Orphan detected; preformatted examples excluded' );
$check( 1 === Link_Index::report( array( 'search' => 'Gardening' ) )['total'], 'Search report' );
$check( 2 === count( Link_Index::report( array(), 2 )['rows'] ), 'Report pagination' );
$check( 2 === Link_Index::report( array( 'category' => $category['term_id'] ) )['total'], 'Category filter' );
$check( 2 === Link_Index::report( array( 'category' => 'Typography' ) )['total'] && 0 === Link_Index::report( array( 'category' => 'Does not exist' ) )['total'], 'Human-readable category filters and unknown-term empty states' );
$suggestions = Link_Index::table( 'suggestions' );
$suggestion = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $suggestions WHERE source_id=%d AND target_id=%d", $source, $target ), ARRAY_A );
$check( $suggestion && $suggestion['insertable'] && $suggestion['score'] >= 25 && false !== strpos( $suggestion['reason'], '/35' ), 'Relevant explainable contextual suggestion' );
$check( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $suggestions WHERE source_id=target_id" ), 'No self-suggestions' );
$check( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $suggestions WHERE source_id=%d AND target_id=%d", $linked, $target ) ), 'Existing destination not suggested' );

$location = Content_Parser::locate( get_post( $source ), 'modern sans serif fonts' );
$check( ! is_wp_error( $location ) && 'modern sans serif fonts' === substr( $source_content, $location['offset'], strlen( $location['text'] ) ), 'Gutenberg byte location preserved' );
$parser_cases = array(
	array( '<p>Modern sans serif fonts.</p>', true, 'Classic editor paragraph' ),
	array( '<p><strong>modern sans serif fonts</strong> improve text.</p>', true, 'Nested formatting retained' ),
	array( '<p>modern <strong>sans serif</strong> fonts.</p>', false, 'Phrase spanning markup refused' ),
	array( '<p><a href="/x/">modern sans serif fonts</a></p>', false, 'Existing hyperlinks protected' ),
	array( '<p title="modern sans serif fonts">Other text.</p>', false, 'HTML attributes protected' ),
	array( '<!-- modern sans serif fonts --><p>Other text.</p>', false, 'HTML comments protected' ),
	array( '<p>modern sans serif fonts; modern sans serif fonts.</p>', false, 'Repeated phrases refused' ),
	array( '<p>premodern sans serif fontsuffix.</p>', false, 'Partial word matches refused' ),
	array( '<pre>modern sans serif fonts</pre>', false, 'Preformatted text protected' ),
	array( '<code>modern sans serif fonts</code>', false, 'Code protected' ),
	array( '<script>modern sans serif fonts</script>', false, 'Scripts protected' ),
	array( '<style>modern sans serif fonts</style>', false, 'Styles protected' ),
	array( '[custom]modern sans serif fonts[/custom]', false, 'Unregistered shortcodes protected' ),
	array( '<!-- wp:vendor/widget --><p>modern sans serif fonts</p><!-- /wp:vendor/widget -->', false, 'Unsupported blocks refused' ),
	array( '<p><strong>modern sans serif fonts</p>', false, 'Unbalanced HTML refused' ),
	array( '<p data-label=">">modern sans serif fonts.</p>', true, 'Quoted angle bracket in attribute parsed' ),
);
foreach ( $parser_cases as $case ) {
	$post = get_post( $source ); $post->post_content = $case[0];
	$check( $case[1] === ! is_wp_error( Content_Parser::locate( $post, 'modern sans serif fonts' ) ), $case[2] );
}
$unicode = get_post( $source ); $unicode->post_content = '<p>Descoperă tipografie românească pentru design.</p>';
$check( ! is_wp_error( Content_Parser::locate( $unicode, 'tipografie românească' ) ), 'Unicode anchor and offsets' );
update_post_meta( $source, '_elementor_edit_mode', 'builder' );
$check( is_wp_error( Content_Parser::locate( get_post( $source ), 'modern sans serif fonts' ) ), 'Page-builder automatic editing disabled' );
delete_post_meta( $source, '_elementor_edit_mode' );

$preview = Content_Editor::preview( $source, $target );
$check( ! is_wp_error( $preview ) && get_post_field( 'post_content', $source ) === $source_content, 'Preview does not mutate content' );
$insert = Content_Editor::insert( $preview['operation_id'] );
$inserted = get_post_field( 'post_content', $source );
$check( 0 === strpos( $inserted, $source_content ) && false !== strpos( substr( $inserted, strlen( $source_content ) ), 'You might also like ' ), 'Insertion adds a related paragraph without changing existing content' );
$check( ! is_wp_error( $insert ) && false !== strpos( $inserted, 'data-kreativ-ilm=' ) && parse_blocks( $inserted )[0]['attrs'] === parse_blocks( $source_content )[0]['attrs'], 'Approved insertion preserves block attributes' );
$check( ! is_wp_error( Content_Editor::insert( $preview['operation_id'] ) ) && get_post_field( 'post_content', $source ) === $inserted, 'Repeated insertion is idempotent' );
$check( is_wp_error( Content_Editor::preview( $source, $target ) ), 'Duplicate destination insertion prevented' );
$added = substr( $inserted, strlen( $source_content ) );
$duplicated = $inserted . $added;
wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $duplicated ) ) );
$check( is_wp_error( Content_Editor::undo( $preview['operation_id'] ) ) && get_post_field( 'post_content', $source ) === $duplicated, 'Undo refuses duplicated paragraphs' );
$wrapped = $source_content . '<!-- wp:group --><div class="wp-block-group">' . $added . '</div><!-- /wp:group -->';
wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $wrapped ) ) );
$check( is_wp_error( Content_Editor::undo( $preview['operation_id'] ) ) && get_post_field( 'post_content', $source ) === $wrapped, 'Undo refuses a paragraph moved into another block' );
wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $inserted . '<p>Later editorial work.</p>' ) ) );
$undo = Content_Editor::undo( $preview['operation_id'] );
$check( ! is_wp_error( $undo ) && get_post_field( 'post_content', $source ) === $source_content . '<p>Later editorial work.</p>', 'Undo removes the paragraph and preserves later edits' );
$check( ! is_wp_error( Content_Editor::undo( $preview['operation_id'] ) ), 'Repeated undo is idempotent' );

Suggestion_Engine::generate( $source );
$preview = Content_Editor::preview( $source, $target );
Content_Editor::insert( $preview['operation_id'] );
$changed = str_replace( 'data-kreativ-ilm=', 'data-edited=', get_post_field( 'post_content', $source ) );
wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $changed ) ) );
$check( is_wp_error( Content_Editor::undo( $preview['operation_id'] ) ) && get_post_field( 'post_content', $source ) === $changed, 'Undo refuses altered link and preserves content' );

wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $source_content ) ) );
Link_Index::scan_post( $source, 'test', new URL_Resolver() ); Suggestion_Engine::generate( $source );
$preview = Content_Editor::preview( $source, $target );
wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $source_content . '<p>New edit.</p>' ) ) );
$check( is_wp_error( Content_Editor::insert( $preview['operation_id'] ) ), 'Changed content after preview rejected' );

wp_update_post( wp_slash( array( 'ID' => $source, 'post_content' => $source_content ) ) );
Link_Index::scan_post( $source, 'test', new URL_Resolver() ); Suggestion_Engine::generate( $source );
$preview = Content_Editor::preview( $source, $target );
$transform = static function ( $content ) { return $content . '<p>Unexpected filter transformation.</p>'; };
add_filter( 'content_save_pre', $transform, 99 );
$failure = Content_Editor::insert( $preview['operation_id'] );
remove_filter( 'content_save_pre', $transform, 99 );
$history_table = Link_Index::table( 'history' );
$check( is_wp_error( $failure ) && $source_content === get_post_field( 'post_content', $source ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT operation_id FROM $history_table WHERE operation_id=%s", $preview['operation_id'] ) ), 'Unexpected save filter rolls back both content and history' );

$settings = Settings::get(); $settings['excluded_urls'] = array( $slug ); update_option( 'kreativ_ilm_settings', $settings );
$check( Link_Index::has_link( $linked, $target ), 'Duplicate prevention ignores URL report exclusions' );
$settings['excluded_urls'] = array(); update_option( 'kreativ_ilm_settings', $settings );

$old_permalink = get_permalink( $target );
wp_update_post( array( 'ID' => $target, 'post_name' => 'renamed-sans-serif-fonts' ) );
$queue_table = Link_Index::table( 'queue' );
$check( (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $queue_table WHERE post_id=%d AND needs_index=1", $linked ) ), 'Permalink changes queue indexed incoming sources' );
$fresh_resolver = new URL_Resolver();
$check( $target === $fresh_resolver->resolve( get_permalink( $target ) ) && 0 === $fresh_resolver->resolve( $old_permalink ), 'Changed canonical permalink resolves without merging obsolete paths' );
Scanner::control( 'cancel' );
for ( $i = 0; $i < 30; ++$i ) { Scanner::step(); }
$linked_row = Link_Index::report( array( 'search' => 'Link Samples' ) )['rows'][0];
$check( 0 === (int) $linked_row['outgoing'], 'Incremental processing re-resolves changed destination URLs' );

$unicode_target = $make( 'Tipografie românească', '<p>Exemple pentru publicații.</p>' );
$unicode_resolver = new URL_Resolver();
$check( $unicode_target === $unicode_resolver->resolve( get_permalink( $unicode_target ) ) && $unicode_target === $unicode_resolver->resolve( rawurldecode( get_permalink( $unicode_target ) ) ), 'Encoded and decoded Unicode permalinks resolve' );

$invalid_settings = Settings::sanitize( array( 'post_types' => array( 'post', 'attachment', 'unknown' ), 'batch_size' => 999, 'min_score' => -9, 'excluded_ids' => '1,2,2,3', 'schedule' => 'every_second' ) );
$check( array( 'post' ) === $invalid_settings['post_types'] && 100 === $invalid_settings['batch_size'] && 'disabled' === $invalid_settings['schedule'] && array( 1, 2, 3 ) === $invalid_settings['excluded_ids'], 'Settings constrain types, schedules, IDs, and batch size' );

wp_set_current_user( 0 );
$check( is_wp_error( Content_Editor::preview( $source, $target ) ) && is_wp_error( Content_Editor::insert( $preview['operation_id'] ) ), 'Unauthorized content edits denied' );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
$check( "'=HYPERLINK(1)" === Export::safe_cell( '=HYPERLINK(1)' ) && "'  +SUM(1)" === Export::safe_cell( '  +SUM(1)' ) && "'\tattack" === Export::safe_cell( "\tattack" ) && 'ordinary' === Export::safe_cell( 'ordinary' ), 'CSV formula and control-prefix injection prevented' );
$lock_a = new Lock( 'test' ); $lock_b = new Lock( 'test' );
$check( $lock_a->acquire() && ! $lock_b->acquire(), 'Atomic concurrent lease exclusion' );
$lock_a->release(); $check( $lock_b->acquire(), 'Lease released for next request' ); $lock_b->release();
update_option( 'kreativ_ilm_lock_expired_test', ( time() - 5 ) . ':expired-owner', false );
$expired_lock = new Lock( 'expired_test' );
$check( $expired_lock->acquire(), 'Expired lease can be atomically recovered' ); $expired_lock->release();

Scanner::control( 'start' ); Scanner::control( 'cancel' );
$check( 'cancelled' === Scanner::step()['status'], 'Cancellation persisted' );
Plugin::deactivate();
$check( ! wp_next_scheduled( 'kreativ_ilm_tick' ) && Link_Index::report()['total'] > 0, 'Deactivation retains data and removes cron' );
Activator::activate();
$check( (bool) wp_next_scheduled( 'kreativ_ilm_tick' ), 'Reactivation schedules work without data loss' );

foreach ( array( 'kreativ-ilm', 'kreativ-ilm-orphaned', 'kreativ-ilm-weak', 'kreativ-ilm-explorer', 'kreativ-ilm-suggestions', 'kreativ-ilm-history', 'kreativ-ilm-settings' ) as $page ) {
	$_GET = array( 'page' => $page ); ob_start(); Admin::render(); $html = ob_get_clean();
	$check( false !== strpos( $html, 'class="wrap kilm"' ) && ! $wpdb->last_error, 'Admin page renders: ' . $page );
}
$preserved_content = get_post_field( 'post_content', $source );
define( 'WP_UNINSTALL_PLUGIN', KREATIV_ILM_FILE );
require KREATIV_ILM_DIR . 'uninstall.php';
$docs_table = Link_Index::table( 'documents' );
$check( $docs_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $docs_table ) ) ), 'Uninstall retains data by default' );
$settings = Settings::get(); $settings['remove_data'] = true; update_option( 'kreativ_ilm_settings', $settings );
kreativ_ilm_uninstall_site();
$check( ! get_option( 'kreativ_ilm_settings' ) && ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $docs_table ) ) ) && $preserved_content === get_post_field( 'post_content', $source ), 'Opted-in uninstall removes plugin data and preserves posts' );
Activator::activate(); Scanner::control( 'start' ); $finish();
WP_CLI::log( sprintf( 'RESULT %d passed; %d failed', $passed, $failed ) );
if ( $failed ) { WP_CLI::halt( 1 ); }
