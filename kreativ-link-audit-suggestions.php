<?php
/**
 * Plugin Name: Kreativ Link Audit and Editorial Suggestions
 * Plugin URI: https://kreativwp.com/plugins/kreativ-internal-links-audit/
 * Description: Scan internal content links, discover relevant linking opportunities, and safely preview, insert, and undo editorial links.
 * Version: 1.0.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: KreativWP
 * Author URI: https://kreativwp.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kreativ-link-audit-suggestions
 * Domain Path: /languages
 *
 * @package KreativInternalLinkManager
 */

defined( 'ABSPATH' ) || exit;

define( 'KREATIV_ILM_VERSION', '1.0.4' );
define( 'KREATIV_ILM_FILE', __FILE__ );
define( 'KREATIV_ILM_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Kreativ\\InternalLinks\\';
		if ( 0 === strpos( $class_name, $prefix ) ) {
			$name = substr( $class_name, strlen( $prefix ) );
			if ( preg_match( '/^[A-Za-z_]+$/', $name ) ) {
				$file = KREATIV_ILM_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'Kreativ\\InternalLinks\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Kreativ\\InternalLinks\\Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'Kreativ\\InternalLinks\\Plugin', 'boot' ) );
