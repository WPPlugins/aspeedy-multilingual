<?php
/**
 * Plugin Name:       aSpeedy Multilingual
 * Description:       Fast multilingual sites. Languages in the URL (/en/), translations linked per page, hreflang, a language switcher block, and no front-end JavaScript libraries.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            forkanhossain
 * Author URI:        https://aspeedy.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aspeedy-multilingual
 * Domain Path:       /languages
 *
 * @package ASpeedy_Multilingual
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ASPEEDY_ML_VERSION', '1.0.0' );
define( 'ASPEEDY_ML_FILE', __FILE__ );
define( 'ASPEEDY_ML_DIR', plugin_dir_path( __FILE__ ) );
define( 'ASPEEDY_ML_URL', plugin_dir_url( __FILE__ ) );

if ( PHP_VERSION_ID < 80100 ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'aSpeedy Multilingual needs PHP 8.1 or newer.', 'aspeedy-multilingual' ) . '</p></div>';
		}
	);
	return;
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'ASpeedy\\Multilingual\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = ASPEEDY_ML_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once ASPEEDY_ML_DIR . 'src/functions.php';

register_activation_hook( __FILE__, array( 'ASpeedy\\Multilingual\\Install', 'activate' ) );

ASpeedy\Multilingual\Plugin::boot();
