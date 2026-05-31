<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Deactivator {

    public static function deactivate() {
        wp_clear_scheduled_hook( 'fictbase_license_recheck' );
        flush_rewrite_rules();
    }
}
