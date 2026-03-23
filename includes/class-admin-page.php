<?php
/**
 * Admin Page — Webhook Rules Manager.
 *
 * Registers the top-level menu, renders the rules list with
 * stat cards, handles rule deletion.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WHC_Admin_Page {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'handle_actions' ) );
    }

    public function add_admin_menu() {
        add_menu_page(
            __( 'Webhooks', 'wp-webhook-connector' ),
            __( 'Webhooks', 'wp-webhook-connector' ),
            'manage_options',
            'whc-webhooks',
            array( $this, 'render_page' ),
            'dashicons-rest-api',
            76
        );

        add_submenu_page(
            'whc-webhooks',
            __( 'All Rules', 'wp-webhook-connector' ),
            __( 'All Rules', 'wp-webhook-connector' ),
            'manage_options',
            'whc-webhooks'
        );
    }

    /**
     * Handle delete action via URL.
     */
    public function handle_actions() {
        if ( ! isset( $_GET['whc_action'] ) || 'delete' !== $_GET['whc_action'] ) {
            return;
        }

        if ( ! isset( $_GET['rule_id'], $_GET['_wpnonce'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( $_GET['_wpnonce'], 'whc_delete_rule_' . $_GET['rule_id'] ) ) {
            wp_die( 'Security check failed.' );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Unauthorized.' );
        }

        WHC_Database::delete_rule( absint( $_GET['rule_id'] ) );

        wp_safe_redirect( admin_url( 'admin.php?page=whc-webhooks&deleted=1' ) );
        exit;
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $rules = WHC_Database::get_rules();
        $stats = WHC_Database::get_log_stats();

        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Webhook Rules', 'wp-webhook-connector' ); ?></h1>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=whc-rule-editor' ) ); ?>" class="page-title-action">
                <?php esc_html_e( 'Add New Rule', 'wp-webhook-connector' ); ?>
            </a>
            <hr class="wp-header-end">

            <?php if ( isset( $_GET['deleted'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rule deleted successfully.', 'wp-webhook-connector' ); ?></p></div>
            <?php endif; ?>

            <?php $this->render_stat_cards( $rules, $stats ); ?>

            <div class="whc-table-wrapper">
                <?php if ( empty( $rules ) ) : ?>
                    <div class="whc-empty-state">
                        <h3>🔗 <?php esc_html_e( 'No webhook rules yet', 'wp-webhook-connector' ); ?></h3>
                        <p><?php esc_html_e( 'Create your first webhook rule to start sending WordPress events to external services.', 'wp-webhook-connector' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=whc-rule-editor' ) ); ?>" class="button button-primary">
                            <?php esc_html_e( 'Create First Rule', 'wp-webhook-connector' ); ?>
                        </a>
                    </div>
                <?php else : ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th class="column-name"><?php esc_html_e( 'Rule Name', 'wp-webhook-connector' ); ?></th>
                                <th class="column-trigger"><?php esc_html_e( 'Trigger', 'wp-webhook-connector' ); ?></th>
                                <th class="column-destination"><?php esc_html_e( 'Destination', 'wp-webhook-connector' ); ?></th>
                                <th class="column-connector"><?php esc_html_e( 'Connector', 'wp-webhook-connector' ); ?></th>
                                <th class="column-status"><?php esc_html_e( 'Status', 'wp-webhook-connector' ); ?></th>
                                <th class="column-last"><?php esc_html_e( 'Last Delivery', 'wp-webhook-connector' ); ?></th>
                                <th class="column-actions"><?php esc_html_e( 'Actions', 'wp-webhook-connector' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $rules as $rule ) : ?>
                                <?php $this->render_rule_row( $rule ); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    private function render_stat_cards( $rules, $stats ) {
        $active = WHC_Database::get_active_rules_count();
        $total  = count( $rules );

        ?>
        <div class="whc-stat-cards">
            <div class="whc-stat-card">
                <span class="whc-stat-icon">📋</span>
                <span class="whc-stat-number"><?php echo esc_html( $total ); ?></span>
                <span class="whc-stat-label"><?php esc_html_e( 'Total Rules', 'wp-webhook-connector' ); ?></span>
            </div>
            <div class="whc-stat-card">
                <span class="whc-stat-icon">✅</span>
                <span class="whc-stat-number"><?php echo esc_html( $active ); ?></span>
                <span class="whc-stat-label"><?php esc_html_e( 'Active', 'wp-webhook-connector' ); ?></span>
            </div>
            <div class="whc-stat-card">
                <span class="whc-stat-icon">📤</span>
                <span class="whc-stat-number"><?php echo esc_html( $stats['total'] ); ?></span>
                <span class="whc-stat-label"><?php esc_html_e( 'Deliveries', 'wp-webhook-connector' ); ?></span>
            </div>
            <div class="whc-stat-card">
                <span class="whc-stat-icon">📊</span>
                <span class="whc-stat-number"><?php echo esc_html( $stats['rate'] ); ?>%</span>
                <span class="whc-stat-label"><?php esc_html_e( 'Success Rate', 'wp-webhook-connector' ); ?></span>
            </div>
            <div class="whc-stat-card <?php echo $stats['failed_24h'] > 0 ? 'whc-stat-alert' : ''; ?>">
                <span class="whc-stat-icon">⚠️</span>
                <span class="whc-stat-number"><?php echo esc_html( $stats['failed_24h'] ); ?></span>
                <span class="whc-stat-label"><?php esc_html_e( 'Failed (24h)', 'wp-webhook-connector' ); ?></span>
            </div>
        </div>
        <?php
    }

    private function render_rule_row( $rule ) {
        $triggers     = WHC_Dispatcher::get_trigger_labels();
        $trigger_label = isset( $triggers[ $rule->trigger_event ] )
            ? $triggers[ $rule->trigger_event ]
            : $rule->trigger_event;

        if ( 'custom_hook' === $rule->trigger_event && ! empty( $rule->custom_hook ) ) {
            $trigger_label = 'Custom: ' . $rule->custom_hook;
        }

        $connector_icons = array(
            'slack' => '💬', 'discord' => '🎮', 'n8n' => '⚡',
            'make' => '🔧', 'custom' => '📝',
        );
        $icon = isset( $connector_icons[ $rule->connector_type ] ) ? $connector_icons[ $rule->connector_type ] : '📝';

        $last = WHC_Database::get_last_delivery( $rule->id );

        $edit_url   = admin_url( 'admin.php?page=whc-rule-editor&rule_id=' . $rule->id );
        $log_url    = admin_url( 'admin.php?page=whc-delivery-log&rule_id=' . $rule->id );
        $delete_url = wp_nonce_url(
            admin_url( 'admin.php?page=whc-webhooks&whc_action=delete&rule_id=' . $rule->id ),
            'whc_delete_rule_' . $rule->id
        );

        $dest_display = wp_parse_url( $rule->destination_url, PHP_URL_HOST ) ?: $rule->destination_url;

        ?>
        <tr data-rule-id="<?php echo esc_attr( $rule->id ); ?>">
            <td class="column-name">
                <a href="<?php echo esc_url( $edit_url ); ?>"><strong><?php echo esc_html( $rule->name ); ?></strong></a>
            </td>
            <td class="column-trigger">
                <span class="whc-trigger-badge"><?php echo esc_html( $trigger_label ); ?></span>
            </td>
            <td class="column-destination">
                <code class="whc-url-display"><?php echo esc_html( $dest_display ); ?></code>
            </td>
            <td class="column-connector">
                <?php echo esc_html( $icon . ' ' . ucfirst( $rule->connector_type ) ); ?>
            </td>
            <td class="column-status">
                <button type="button" class="whc-toggle-btn whc-status-<?php echo esc_attr( $rule->status ); ?>"
                        data-rule-id="<?php echo esc_attr( $rule->id ); ?>">
                    <?php echo 'active' === $rule->status ? esc_html__( 'Active', 'wp-webhook-connector' ) : esc_html__( 'Inactive', 'wp-webhook-connector' ); ?>
                </button>
            </td>
            <td class="column-last">
                <?php if ( $last ) : ?>
                    <span class="whc-badge whc-badge-<?php echo esc_attr( $last->status ); ?>">
                        <?php echo esc_html( $last->response_code ); ?>
                    </span>
                    <small><?php echo esc_html( human_time_diff( strtotime( $last->created_at ), current_time( 'timestamp' ) ) ); ?> ago</small>
                <?php else : ?>
                    <span class="whc-muted">—</span>
                <?php endif; ?>
            </td>
            <td class="column-actions">
                <a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'wp-webhook-connector' ); ?></a> |
                <a href="<?php echo esc_url( $log_url ); ?>"><?php esc_html_e( 'Log', 'wp-webhook-connector' ); ?></a> |
                <a href="<?php echo esc_url( $delete_url ); ?>" class="whc-delete-link" onclick="return confirm(whcData.strings.confirm);">
                    <?php esc_html_e( 'Delete', 'wp-webhook-connector' ); ?>
                </a>
            </td>
        </tr>
        <?php
    }
}