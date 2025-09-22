<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package QuickBuy Again
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Example: delete plugin options from the database
delete_option('quick_buy_enable');
delete_option('quick_buy_button_text');
delete_option('quick_buy_button_color');


