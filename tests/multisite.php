<?php
/** Site-isolation and per-site uninstall checks for a disposable multisite network. */
defined( 'ABSPATH' ) || exit;

use Kreativ\InternalLinks\Activator;
use Kreativ\InternalLinks\Link_Index;
use Kreativ\InternalLinks\Scanner;
use Kreativ\InternalLinks\Settings;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! getenv( 'KREATIV_ILM_TEST_SITE' ) || ! is_multisite() ) {
	exit( 'Use WP-CLI on a disposable multisite network with KREATIV_ILM_TEST_SITE=1.' );
}

( static function () {
	global $wpdb;
	$checks = 0;
	$check = static function ( $condition, $label ) use ( &$checks ) {
		if ( ! $condition ) { WP_CLI::error( 'FAIL ' . $label ); }
		++$checks; WP_CLI::log( 'PASS ' . $label );
	};
	$main_id = get_current_blog_id();
	$network = get_network();
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	wp_set_current_user( $admin );
	$site_id = wpmu_create_blog( $network->domain, trailingslashit( $network->path ) . 'kilm-isolation-' . wp_rand( 1000, 9999 ) . '/', 'Kreativ isolated site', $admin );
	if ( is_wp_error( $site_id ) ) { WP_CLI::error( $site_id->get_error_message() ); }
	$main_table = Link_Index::table( 'documents' );
	$main_settings = Settings::get(); $main_settings['weak_threshold'] = 7; $main_settings['remove_data'] = false;
	update_option( 'kreativ_ilm_settings', $main_settings );
	$main_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $main_table" );
	switch_to_blog( $site_id );
	$id = wp_insert_post( array( 'post_title' => 'Secondary site fixture', 'post_content' => '<p>Isolated published content.</p>', 'post_status' => 'publish' ) );
	$secondary_table = Link_Index::table( 'documents' );
	$check( $main_table !== $secondary_table && get_option( 'kreativ_ilm_db_version' ) === KREATIV_ILM_VERSION, 'Secondary site lazily provisions separate tables' );
	$check( 2 === Settings::get()['weak_threshold'], 'Secondary site does not inherit main-site settings' );
	Scanner::control( 'start' );
	for ( $i = 0; $i < 30 && 'running' === Scanner::status()['status']; ++$i ) { Scanner::step(); }
	$check( 'completed' === Scanner::status()['status'] && Link_Index::report( array( 'search' => 'Secondary site fixture' ) )['total'] === 1, 'Secondary site can scan independently' );
	$settings = Settings::get(); $settings['remove_data'] = true; update_option( 'kreativ_ilm_settings', $settings );
	$secondary_content = get_post_field( 'post_content', $id );
	restore_current_blog();
	$check( 7 === Settings::get()['weak_threshold'] && $main_count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $main_table" ), 'Switching back preserves main-site settings and graph' );
	define( 'WP_UNINSTALL_PLUGIN', KREATIV_ILM_FILE );
	require KREATIV_ILM_DIR . 'uninstall.php';
	$check( $main_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $main_table ) ) ), 'Network uninstall respects main-site retention' );
	switch_to_blog( $site_id );
	$check( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $secondary_table ) ) ) && $secondary_content === get_post_field( 'post_content', $id ), 'Network uninstall removes opted-in site data but preserves its content' );
	Activator::activate();
	restore_current_blog();
	Activator::activate();
	$check( $main_id === get_current_blog_id(), 'Network cleanup restores the calling site context' );
	WP_CLI::log( sprintf( 'RESULT %d multisite checks passed', $checks ) );
} )();
