<?php
/**
 * Plugin Name:       Chairside
 * Plugin URI:        https://github.com/amancollective/chairside
 * Description:       Sell and renew dental membership plans on your practice's own site: plan pages, sign-up with Stripe card payments, automatic renewals, a member list with benefits used, and a page where patients manage their plan.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Aman Dudeja
 * Author URI:        https://amandudeja.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chairside
 *
 * @package Chairside
 */

defined( 'ABSPATH' ) || exit;

define( 'CHAIRSIDE_VERSION', '1.0.0' );
define( 'CHAIRSIDE_FILE', __FILE__ );
define( 'CHAIRSIDE_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Chairside\\' ) ) {
			return;
		}
		$file = CHAIRSIDE_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 10 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

add_action( 'plugins_loaded', array( 'Chairside\\Plugin', 'boot' ) );
register_activation_hook( __FILE__, array( 'Chairside\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Chairside\\Plugin', 'deactivate' ) );
