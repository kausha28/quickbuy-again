<?php
/**
 * Plugin Name: QuickBuy Again
 * Description: QuickBuy Again adds a convenient "Reorder Again" button to the WooCommerce My Account → Orders section, allowing customers to quickly repurchase previous orders. The plugin checks for current stock availability and updated prices before processing, ensuring a smooth and accurate reordering experience.
 * Version: 1.0
 * Author: Aperion IT Solutions
 * Author URI: https://www.gnu.org/licenses/gpl-2.0.html
 * License: GPLv2 or later
 * Text Domain: quickbuy-again
 */

if (!defined('ABSPATH')) {
    exit; // Prevent direct access.
}

// Define plugin constants
define('QUICKBUY_AGAIN_VERSION', '1.0');
define('QUICKBUY_AGAIN_PLUGIN_URL', plugin_dir_url(__FILE__));

class QuickBuy_Again {

    public function __construct() {
        
        add_action('wp_enqueue_scripts', [$this, 'qkbuy_enqueue_scripts']);
        add_filter('woocommerce_my_account_my_orders_actions', [$this, 'qkbuy_add_button'], 10, 2);
        add_action('template_redirect', [$this, 'qkbuy_handle']);
        add_filter('woocommerce_settings_tabs_array', [$this, 'qkbuy_settings_tab'], 30);
        add_action('woocommerce_settings_tabs_quick_buy_settings', [$this, 'qkbuy_settings_content']);
        add_action('woocommerce_update_options_quick_buy_settings', [$this, 'qkbuy_save_settings']);
        add_action('wp', [$this, 'qkbuy_remove_default_order_again_button']);

    }

    public function qkbuy_enqueue_scripts() {
        
        $version = QUICKBUY_AGAIN_VERSION;

        wp_enqueue_script(
            'quick-buy-js',
            QUICKBUY_AGAIN_PLUGIN_URL . 'js/quick-buy.js',
            ['jquery'],
            $version,
            true
        );

        $qkbuy_button_color = get_option('quick_buy_button_color', '#000000');
        wp_localize_script('quick-buy-js', 'quickBuySettings', array(
            'buttonColor' => $qkbuy_button_color
        ));

        wp_enqueue_style(
            'quick-buy-css',
            QUICKBUY_AGAIN_PLUGIN_URL . 'css/quick-buy.css',
            [],
            $version
        );
    }

    public function qkbuy_add_button($actions, $order) {
        if (!is_a($order, 'WC_Order')) {
            return $actions;
        }

        $enabled = get_option('quick_buy_enable', 'no');
        if ($enabled !== 'yes') {
            return $actions;
        }

        $order_id = $order->get_id();
        $button_text = esc_html(get_option('quick_buy_button_text', 'Quick Buy'));
        $button_color = esc_attr(get_option('quick_buy_button_color', 'red'));

        $reorder_url = esc_url(wp_nonce_url(
            add_query_arg('quick_buy_order_id', $order_id),
            'quick_buy_order_nonce'
        ));

        add_action('wp_enqueue_scripts', function () use ($button_color) {
            wp_add_inline_style('oneclick-reorder-button-css', ".quick_buy { background-color: {$button_color}; color: white !important; padding: 10px 15px; border-radius: 5px; text-decoration: none; display: inline-block; font-weight: bold; }");
        });

        $actions['quick_buy'] = array(
            'url'  => $reorder_url,
            'name' => $button_text,
        );

        return $actions;
    }

    public function qkbuy_handle() {
        if (!isset($_GET['quick_buy_order_id'])) {
            return;
        }

        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'quick_buy_order_nonce')) {
            wp_die(
                esc_html__('Security check failed. Please try again.', 'quickbuy-again'),
                esc_html__('Error', 'quickbuy-again'),
                403
            );
        }

        $order_id = isset($_GET['quick_buy_order_id']) ? absint(sanitize_text_field(wp_unslash($_GET['quick_buy_order_id']))) : 0;

        if (!$order_id) {
            wc_add_notice(__('Invalid order ID.', 'quickbuy-again'), 'error');
            return;
        }

        $order = wc_get_order($order_id);

        if (!$order || (int) $order->get_user_id() !== get_current_user_id()) {
            wc_add_notice(__('Invalid order.', 'quickbuy-again'), 'error');
            return;
        }

        $added_to_cart = false;

        foreach ($order->get_items() as $item) {
            $product_id   = $item->get_product_id();
            $variation_id = $item->get_variation_id();
            $quantity     = $item->get_quantity();
            $product      = wc_get_product($variation_id ? $variation_id : $product_id);

            if (!$product) {
                continue;
            }

            if (!$product->is_in_stock()) {
                // Translators: %s represents the product name.
                wc_add_notice(sprintf(__('The product "%s" is out of stock and was not added to the cart.', 'quickbuy-again'), $product->get_name()), 'error');
                continue;
            }

            if ($product->is_purchasable()) {
                WC()->cart->add_to_cart($product_id, $quantity, $variation_id);
                $added_to_cart = true;
            }
        }

        if ($added_to_cart) {
            wc_add_notice(__('Your past order items have been added to the cart.', 'quickbuy-again'), 'success');
            wp_redirect(wc_get_cart_url());
            exit;
        } else {
            wc_add_notice(__('No valid items were added to the cart.', 'quickbuy-again'), 'error');
        }
    }

    public function qkbuy_settings_tab($settings_tabs) {
        $settings_tabs['quick_buy_settings'] = __('Quick Buy Settings', 'quickbuy-again');
        return $settings_tabs;
    }

    public function qkbuy_settings_content() {
        woocommerce_admin_fields($this->qkbuy_get_settings());
    }

    public function qkbuy_save_settings() {
        woocommerce_update_options($this->qkbuy_get_settings());
    }

    private function qkbuy_get_settings() {
        return [
            'section_title' => [
                'name' => __('Quick Buy Again Settings', 'quickbuy-again'),
                'type' => 'title',
                'desc' => '',
                'id' => 'quick_buy_settings_section'
            ],
            'enable_button' => [
                'name' => __('Enable', 'quickbuy-again'),
                'type' => 'checkbox',
                'desc' => '',
                'id' => 'quick_buy_enable'
            ],
            'button_text' => [
                'name' => __('Button Text', 'quickbuy-again'),
                'type' => 'text',
                'desc' => 'Customize the text for the Buy button.',
                'id' => 'quick_buy_button_text',
                'default' => 'Quick Buy'
            ],
            'button_color' => [
                'name' => __('Button Color', 'quickbuy-again'),
                'type' => 'color',
                'desc' => 'Choose a color for the Quick Buy button.',
                'id' => 'quick_buy_button_color',
                'default' => '#000000'
            ],
            'section_end' => [
                'type' => 'sectionend',
                'id' => 'quick_buy_settings_section_end'
            ]
        ];
    }

    public function qkbuy_remove_default_order_again_button() {
        if (is_wc_endpoint_url('view-order')) {
            remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
        }
    }
}

new QuickBuy_Again();