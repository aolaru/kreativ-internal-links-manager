<?php
/**
 * Atomic, expiring database leases.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Atomic, expiring database leases.
 */
class Lock {
	/**
	 * Site-local option name.
	 *
	 * @var string
	 */
	private $key;
	/**
	 * Current lease owner and expiry.
	 *
	 * @var string
	 */
	private $value;

	/**
	 * Select a site-local lock name.
	 *
	 * @param string $name Site-local lease name.
	 */
	public function __construct( $name ) {
		$this->key = 'kreativ_ilm_lock_' . sanitize_key( $name );
	}

	/**
	 * Acquire an atomic lease, replacing only an expired owner.
	 *
	 * @param int $ttl Lease lifetime in seconds.
	 * @return bool
	 */
	public function acquire( $ttl = 300 ) {
		global $wpdb;
		$this->value = ( time() + $ttl ) . ':' . wp_generate_uuid4();
		// add_option() performs an upsert and is not a mutex when two requests race its cache check.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", $this->key, $this->value ) );
		if ( 1 === $inserted ) {
			wp_cache_delete( $this->key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return true;
		}
		$old = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->key ) );
		if ( $old && (int) $old < time() ) {
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $this->value, $this->key, $old ) );
			wp_cache_delete( $this->key, 'options' );
			return 1 === $changed;
		}
		return false;
	}

	/**
	 * Release this owner’s lease without deleting a newer lease.
	 *
	 * @return void
	 */
	public function release() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $this->key, $this->value ) );
		wp_cache_delete( $this->key, 'options' );
	}
}
