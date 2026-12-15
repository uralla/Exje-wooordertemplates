<?php
/**
 * Plugin Name: EXJE — Шаблоны писем WooCommerce
 * Description: Ручные письма из карточки заказа с проверкой получателя и предпросмотром.
 * Version: 0.1.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: exje-order-templates
 */

defined('ABSPATH') || exit;

add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        return;
    }
    require_once __DIR__ . '/includes/message.php';
    require_once __DIR__ . '/includes/admin.php';
    add_action('admin_menu', '\EXJE\OrderMail\menu');
    add_action('admin_post_exje_order_mail_settings', '\EXJE\OrderMail\save_settings');
    // The full-width hook is available since WooCommerce 7.9. The older hook is a fallback.
    add_action('woocommerce_admin_order_data_after_payment_info', '\EXJE\OrderMail\order_box');
    add_action('woocommerce_admin_order_data_after_order_details', '\EXJE\OrderMail\order_box');
    add_action('wp_ajax_exje_order_mail_preview', '\EXJE\OrderMail\ajax_preview');
    add_action('wp_ajax_exje_order_mail_send', '\EXJE\OrderMail\ajax_send');
});
