<?php
/**
 * Settings API integration.
 *
 * @package KreativInternalLinkManager
 */

namespace Kreativ\InternalLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated analysis tables require direct SQL and current transactional reads.

/**
 * Settings API integration.
 */
class Settings {
	/**
	 * Return conservative analysis defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'          => array( 'post', 'page' ),
			'batch_size'          => 25,
			'weak_threshold'      => 2,
			'max_suggestions'     => 5,
			'min_score'           => 25,
			'excessive_outgoing'  => 50,
			'excluded_categories' => array(),
			'excluded_ids'        => array(),
			'excluded_urls'       => array(),
			'schedule'            => 'disabled',
			'remove_data'         => false,
		);
	}

	/**
	 * Read settings with defaults for newly introduced fields.
	 *
	 * @return array
	 */
	public static function get() {
		return wp_parse_args( get_option( 'kreativ_ilm_settings', array() ), self::defaults() );
	}

	/**
	 * Register the Settings API section and fields.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'kreativ_ilm',
			'kreativ_ilm_settings',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
		add_settings_section( 'kreativ_ilm_analysis', __( 'Analysis preferences', 'kreativ-link-audit-suggestions' ), '__return_false', 'kreativ-ilm-settings' );
		$fields = array(
			'post_types'          => __( 'Enabled public post types', 'kreativ-link-audit-suggestions' ),
			'batch_size'          => __( 'Posts per batch (1–100)', 'kreativ-link-audit-suggestions' ),
			'weak_threshold'      => __( 'Weak-link incoming threshold', 'kreativ-link-audit-suggestions' ),
			'excessive_outgoing'  => __( 'Excessive outgoing link threshold', 'kreativ-link-audit-suggestions' ),
			'max_suggestions'     => __( 'Maximum suggestions per post (1–20)', 'kreativ-link-audit-suggestions' ),
			'min_score'           => __( 'Minimum relevance score (1–100)', 'kreativ-link-audit-suggestions' ),
			'excluded_categories' => __( 'Excluded category IDs (comma separated)', 'kreativ-link-audit-suggestions' ),
			'excluded_ids'        => __( 'Excluded post IDs (comma separated)', 'kreativ-link-audit-suggestions' ),
			'excluded_urls'       => __( 'Excluded URL fragments (one per line, literal match)', 'kreativ-link-audit-suggestions' ),
			'schedule'            => __( 'Scheduled full scan', 'kreativ-link-audit-suggestions' ),
			'remove_data'         => __( 'Delete plugin data on uninstall', 'kreativ-link-audit-suggestions' ),
		);
		foreach ( $fields as $key => $label ) {
			$args = array(
				'key'   => $key,
				'title' => $label,
			);
			if ( ! in_array( $key, array( 'post_types', 'remove_data' ), true ) ) {
				$args['label_for'] = 'kreativ-ilm-' . $key;
			}
			add_settings_field(
				$key,
				$label,
				array( __CLASS__, 'field' ),
				'kreativ-ilm-settings',
				'kreativ_ilm_analysis',
				$args
			);
		}
	}

	/**
	 * Validate settings and clamp resource limits.
	 *
	 * @param array $input Submitted option values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		$out['post_types'] = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ), $types ) );
		foreach ( array(
			'batch_size'         => 100,
			'weak_threshold'     => 100,
			'max_suggestions'    => 20,
			'min_score'          => 100,
			'excessive_outgoing' => 10000,
		) as $key => $max ) {
			$out[ $key ] = max( 1, min( $max, absint( $input[ $key ] ?? $out[ $key ] ) ) );
		}
		foreach ( array( 'excluded_categories', 'excluded_ids' ) as $key ) {
			$out[ $key ] = array_slice( array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', is_array( $input[ $key ] ?? '' ) ? implode( ',', $input[ $key ] ) : (string) ( $input[ $key ] ?? '' ) ) ) ) ) ), 0, 1000 );
		}
		$patterns             = is_array( $input['excluded_urls'] ?? '' ) ? $input['excluded_urls'] : explode( "\n", (string) ( $input['excluded_urls'] ?? '' ) );
		$out['excluded_urls'] = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', $patterns ) ) ), 0, 100 );
		$out['schedule']      = in_array( $input['schedule'] ?? '', array( 'disabled', 'daily', 'weekly' ), true ) ? $input['schedule'] : 'disabled';
		$out['remove_data']   = ! empty( $input['remove_data'] );
		return $out;
	}

	/**
	 * Render an escaped native Settings API control.
	 *
	 * @param array $args Settings field arguments.
	 * @return void
	 */
	public static function field( $args ) {
		$key   = $args['key'];
		$value = self::get()[ $key ];
		$name  = 'kreativ_ilm_settings[' . $key . ']';
		$id    = 'kreativ-ilm-' . $key;
		if ( 'post_types' === $key ) {
			echo '<fieldset id="' . esc_attr( $id ) . '"><legend class="screen-reader-text">' . esc_html( $args['title'] ) . '</legend>';
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
				if ( 'attachment' === $type->name ) {
					continue;
				}
				echo '<label class="kilm-check"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $type->name ) . '" ' . checked( in_array( $type->name, $value, true ), true, false ) . '> ' . esc_html( $type->labels->name ) . '</label> ';
			}
			echo '</fieldset>';
		} elseif ( 'schedule' === $key ) {
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( array(
				'disabled' => __( 'Disabled', 'kreativ-link-audit-suggestions' ),
				'daily'    => __( 'Daily', 'kreativ-link-audit-suggestions' ),
				'weekly'   => __( 'Weekly', 'kreativ-link-audit-suggestions' ),
			) as $option => $label ) {
				echo '<option value="' . esc_attr( $option ) . '" ' . selected( $value, $option, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'remove_data' === $key ) {
			echo '<label><input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="checkbox" value="1" ' . checked( $value, true, false ) . '> ' . esc_html__( 'Remove indexes, settings, and change history. Inserted links remain in posts.', 'kreativ-link-audit-suggestions' ) . '</label>';
		} elseif ( 'excluded_urls' === $key ) {
			echo '<textarea class="large-text" rows="4" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( implode( "\n", $value ) ) . '</textarea>';
		} else {
			$is_ids = is_array( $value );
			echo '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="' . ( $is_ids ? 'text' : 'number' ) . '" class="regular-text" value="' . esc_attr( $is_ids ? implode( ',', $value ) : $value ) . '"' . ( $is_ids ? '' : ' min="1"' ) . '>';
		}
	}
}
