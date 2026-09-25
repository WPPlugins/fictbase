<?php
/**
 * Plugin Name:       FICTBASE
 * Plugin URI:        https://fictbase.com/docs
 * Description:       Publish serialized fiction on WordPress. Own your audience.
 * Version:           2.8.0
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

define( 'FICTBASE_VERSION',    '2.8.0' );
define( 'FICTBASE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FICTBASE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once FICTBASE_PLUGIN_DIR . 'includes/class-fictbase.php';
// Loaded here, ahead of the activator, because the upgrade routine backfills
// access_level using this class's constants.
require_once FICTBASE_PLUGIN_DIR . 'includes/class-entitlements.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-pricing.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-orders.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-access.php';
// Before the activator: run_migrations() reads its backfill constants.
require_once FICTBASE_PLUGIN_DIR . 'includes/class-comments.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-activator.php';
require_once FICTBASE_PLUGIN_DIR . 'includes/class-deactivator.php';

register_activation_hook(   __FILE__, [ 'Fictbase_Activator',   'activate'   ] );
register_deactivation_hook( __FILE__, [ 'Fictbase_Deactivator', 'deactivate' ] );

$fictbase = new Fictbase();
$fictbase->run();
