<?php
/**
 * Plugin Name:       FICTBASE
 * Plugin URI:        https://fictbase.com/docs
 * Description:       Publish serialized fiction on WordPress. Own your audience.
 * Version:           2.2.16
 * Requires at least: 6.3
 * Requires PHP:      8.0
 * Author:            FICTBASE
 * Author URI:        https://fictbase.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fictbase
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'FICTBASE_VERSION',    '2.2.16' );
define( 'FICTBASE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FICTBASE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once FICTBASE_PLUGIN_DIR . 'includes/class-fictbase.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-activator.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-deactivator.php';

register_activation_hook(   __FILE__, [ 'Fictbase_Activator',   'activate'   ] );
register_deactivation_hook( __FILE__, [ 'Fictbase_Deactivator', 'deactivate' ] );

$fictbase = new Fictbase();
$fictbase->run();
