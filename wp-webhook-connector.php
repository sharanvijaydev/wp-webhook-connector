<?php
/**
 * Plugin Name: WP Webhook Connector
 * Plugin URI:  https://github.com/sharanvijaydev/wp-webhook-connector
 * Description: Connect WordPress events to external services via outgoing webhooks. Supports Slack, Discord, n8n, Make.com, and any custom API. Features 12 trigger events, merge tags, connector templates, delivery logging, test & retry, and WooCommerce support.
 * Version:     1.0.0
 * Author:      R Saravanan
 * Author URI:  https://www.linkedin.com/in/sharanvijay/
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: wp-webhook-connector
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WHC_VERSION', '1.0.0' );
define( 'WHC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WHC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WHC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once WHC_PLUGIN_DIR . 'includes/class-database.php';
require_once WHC_PLUGIN_DIR . 'includes/class-merge-tags.php';
require_once WHC_PLUGIN_DIR . 'includes/class-admin-page.php';
require_once WHC_PLUGIN_DIR . 'includes/class-rule-editor.php';
require_once WHC_PLUGIN_DIR . 'includes/class-dispatcher.php';
require_once WHC_PLUGIN_DIR . 'includes/class-delivery-log.php';
require_once WHC_PLUGIN_DIR . 'includes/class-ajax-handler.php';

/**
 * Main Plugin Class — Singleton.
 */
final class WP_Webhook_Connector {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        new WHC_Admin_Page();
        new WHC_Rule_Editor();
        new WHC_Delivery_Log();
        new WHC_Dispatcher();
        new WHC_Ajax_Handler();

        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'plugin_action_links_' . WHC_PLUGIN_BASENAME, array( $this, 'add_plugin_links' ) );
    }

    public function enqueue_assets( $hook ) {
        $allowed = array(
            'toplevel_page_whc-webhooks',
            'webhooks_page_whc-rule-editor',
            'webhooks_page_whc-delivery-log',
        );

        if ( ! in_array( $hook, $allowed, true ) ) {
            return;
        }

        wp_enqueue_style( 'whc-admin', WHC_PLUGIN_URL . 'assets/css/admin.css', array(), WHC_VERSION );
        wp_enqueue_script( 'whc-admin', WHC_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), WHC_VERSION, true );

        wp_localize_script( 'whc-admin', 'whcData', array(
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'whc_nonce' ),
            'templates'  => WHC_Rule_Editor::get_connector_templates(),
            'strings'    => array(
                'testing'    => __( 'Sending...', 'wp-webhook-connector' ),
                'retrying'   => __( 'Retrying...', 'wp-webhook-connector' ),
                'confirm'    => __( 'Are you sure you want to delete this rule?', 'wp-webhook-connector' ),
                'testBtn'    => __( 'Send Test Webhook', 'wp-webhook-connector' ),
            ),
        ) );
    }

    public function add_plugin_links( $links ) {
        $url  = admin_url( 'admin.php?page=whc-webhooks' );
        $link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Webhooks', 'wp-webhook-connector' ) . '</a>';
        array_unshift( $links, $link );
        return $links;
    }
}

register_activation_hook( __FILE__, function () {
    WHC_Database::create_tables();
} );

register_deactivation_hook( __FILE__, function () {
    // Tables remain for data preservation.
} );

add_action( 'plugins_loaded', function () {
    WP_Webhook_Connector::get_instance();
} );