<?php
/**
 * Plugin Name: EXJE — Шаблоны писем WooCommerce
 * Description: Ручные письма из карточки заказа с проверкой получателя и предпросмотром.
 * Version: 0.1.9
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
    add_action('admin_enqueue_scripts', '\EXJE\OrderMail\notes_copy_assets');
    add_filter('woocommerce_get_order_note', '\EXJE\OrderMail\format_legacy_mail_note');
    add_action('admin_post_exje_order_mail_settings', '\EXJE\OrderMail\save_settings');
    add_action('add_meta_boxes', '\EXJE\OrderMail\extend_order_notes', 100, 2);
    add_action('wp_ajax_exje_order_mail_preview', '\EXJE\OrderMail\ajax_preview');
    add_action('wp_ajax_exje_order_mail_send', '\EXJE\OrderMail\ajax_send');
});
