<?php
/**
 * Optional, site-local removal. Published content is never changed.
 *
 * @package KreativInternalLinkManager
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uninstall removes dedicated plugin storage without caching.

/**
 * Remove this site’s data only when its own uninstall preference permits it.
 *
 * @return void
 */
function kreativ_ilm_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'kreativ_ilm_settings', array() );
	wp_clear_scheduled_hook( 'kreativ_ilm_tick' );
	wp_clear_scheduled_hook( 'kreativ_ilm_continue' );
	if ( empty( $settings['remove_data'] ) ) {
		return;
	}
	foreach ( array( 'documents', 'links', 'terms', 'suggestions', 'history', 'queue' ) as $suffix ) {
		$table = $wpdb->prefix . 'kreativ_ilm_' . $suffix;
		$wpdb->query( "DROP TABLE IF EXISTS $table" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Trusted prefix and fixed table names.
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'kreativ_ilm_' ) . '%', $wpdb->esc_like( '_transient_kreativ_ilm_' ) . '%', $wpdb->esc_like( '_transient_timeout_kreativ_ilm_' ) . '%' ) );
	wp_cache_flush();
}

if ( is_multisite() ) {
	$kreativ_ilm_offset = 0;
	do {
		$kreativ_ilm_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $kreativ_ilm_offset,
			)
		);
		foreach ( $kreativ_ilm_sites as $kreativ_ilm_site_id ) {
			switch_to_blog( $kreativ_ilm_site_id );
			kreativ_ilm_uninstall_site();
			restore_current_blog();
		}
		$kreativ_ilm_offset += 100;
		$kreativ_ilm_count   = count( $kreativ_ilm_sites );
	} while ( 100 === $kreativ_ilm_count );
} else {
	kreativ_ilm_uninstall_site();
}
