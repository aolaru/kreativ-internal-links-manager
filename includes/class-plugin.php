<?php
/**
 * Plugin services and WordPress hooks.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Register site-local services and WordPress hooks.
 */
class Plugin {
	/**
	 * Register site-local services and WordPress hooks.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( get_option( 'kreativ_ilm_db_version' ) !== KREATIV_ILM_VERSION ) {
			try {
				Activator::install();
			} catch ( \RuntimeException $error ) {
				add_action(
					'admin_notices',
					static function () use ( $error ) {
						if ( current_user_can( 'manage_options' ) ) {
							echo '<div class="notice notice-error"><p>' . esc_html( $error->getMessage() ) . '</p></div>';
						}
					}
				);
				return;
			}
		}
		self::schedule();
		add_action( 'kreativ_ilm_tick', array( __CLASS__, 'tick' ) );
		add_action( 'kreativ_ilm_continue', array( __CLASS__, 'tick' ) );
		add_action( 'save_post', array( __CLASS__, 'changed' ), 20, 1 );
		add_action( 'deleted_post', array( __CLASS__, 'deleted' ), 10, 2 );
		add_action( 'set_object_terms', array( __CLASS__, 'changed' ), 20, 1 );
		add_action( 'updated_option', array( __CLASS__, 'option_changed' ), 10, 3 );
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( Admin::class, 'assets' ) );
		add_action( 'wp_ajax_kreativ_ilm', array( Admin::class, 'ajax' ) );
		add_action( 'admin_post_kreativ_ilm_export', array( Export::class, 'download' ) );
	}

	/**
	 * Queue affected analysis without scanning in save hooks.
	 *
	 * @param int $id WordPress post ID.
	 * @return void
	 */
	public static function changed( $id ) {
		if ( ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) ) {
			Link_Index::invalidate( (int) $id );
			if ( ! wp_next_scheduled( 'kreativ_ilm_continue' ) ) {
				wp_schedule_single_event( time() + 30, 'kreativ_ilm_continue' );
			}
		}
	}

	/**
	 * Invalidate removed published objects without queuing revision deletions.
	 *
	 * @param int      $id Deleted post ID.
	 * @param \WP_Post $post Deleted post snapshot.
	 * @return void
	 */
	public static function deleted( $id, $post ) {
		if ( 'revision' !== $post->post_type ) {
			Link_Index::invalidate( (int) $id );
		}
	}

	/**
	 * Mark global URL or analysis configuration changes for refresh.
	 *
	 * @param string $name Site-local lease name.
	 * @param mixed  $old Previous option value.
	 * @param mixed  $new_value Updated option value.
	 * @return void
	 */
	public static function option_changed( $name, $old, $new_value ) {
		if ( in_array( $name, array( 'permalink_structure', 'home', 'kreativ_ilm_settings' ), true ) && $old !== $new_value ) {
			update_option( 'kreativ_ilm_refresh_needed', true, false );
			if ( 'kreativ_ilm_settings' === $name ) {
				delete_option( 'kreativ_ilm_next_scan' );
			}
		}
	}

	/**
	 * Ensure the low-frequency maintenance event exists.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'kreativ_ilm_tick' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'kreativ_ilm_tick' );
		}
	}

	/**
	 * Continue a scan or process incremental work through cron.
	 *
	 * @return void
	 */
	public static function tick() {
		$settings = Settings::get();
		$state    = Scanner::status();
		if ( 'disabled' !== $settings['schedule'] && ! in_array( $state['status'], array( 'running', 'paused', 'error' ), true ) && time() >= (int) get_option( 'kreativ_ilm_next_scan', 0 ) ) {
			Scanner::control( 'start' );
			update_option( 'kreativ_ilm_next_scan', time() + ( 'weekly' === $settings['schedule'] ? WEEK_IN_SECONDS : DAY_IN_SECONDS ), false );
		}
		Scanner::step();
		global $wpdb;
		$queue = Link_Index::table( 'queue' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers and SQL operators are validated or fixed; all dynamic values are prepared.
		$pending = (bool) $wpdb->get_var( "SELECT post_id FROM $queue LIMIT 1" );
		$status  = Scanner::status()['status'];
		if ( ( 'running' === $status || ( $pending && ! in_array( $status, array( 'paused', 'error' ), true ) ) ) && ! wp_next_scheduled( 'kreativ_ilm_continue' ) ) {
			wp_schedule_single_event( time() + 30, 'kreativ_ilm_continue' );
		}
	}

	/**
	 * Stop scheduled work while retaining analysis and history.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'kreativ_ilm_tick' );
		wp_clear_scheduled_hook( 'kreativ_ilm_continue' );
	}
}
