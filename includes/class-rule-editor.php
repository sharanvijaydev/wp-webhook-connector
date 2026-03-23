<?php
/**
 * Rule Editor — Add / Edit Webhook Rules.
 *
 * Renders the form, handles saving, and provides connector
 * template definitions for the JavaScript pre-fill system.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WHC_Rule_Editor {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_submenu' ) );
        add_action( 'admin_init', array( $this, 'handle_save' ) );
    }

    public function add_submenu() {
        add_submenu_page(
            'whc-webhooks',
            __( 'Add New Rule', 'wp-webhook-connector' ),
            __( 'Add New', 'wp-webhook-connector' ),
            'manage_options',
            'whc-rule-editor',
            array( $this, 'render_page' )
        );
    }

    /**
     * Process form submission.
     */
    public function handle_save() {
        if ( ! isset( $_POST['whc_save_rule'] ) ) {
            return;
        }

        if ( ! isset( $_POST['whc_rule_nonce'] ) || ! wp_verify_nonce( $_POST['whc_rule_nonce'], 'whc_save_rule' ) ) {
            wp_die( 'Security check failed.' );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Unauthorized.' );
        }

        $rule_id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;

        // Build headers array from dynamic rows.
        $header_keys   = isset( $_POST['header_key'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['header_key'] ) ) : array();
        $header_values = isset( $_POST['header_value'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['header_value'] ) ) : array();
        $headers       = array();

        foreach ( $header_keys as $i => $key ) {
            if ( ! empty( $key ) && isset( $header_values[ $i ] ) ) {
                $headers[ $key ] = $header_values[ $i ];
            }
        }

        $data = array(
            'name'             => sanitize_text_field( wp_unslash( $_POST['rule_name'] ?? '' ) ),
            'trigger_event'    => sanitize_key( $_POST['trigger_event'] ?? '' ),
            'custom_hook'      => sanitize_text_field( wp_unslash( $_POST['custom_hook'] ?? '' ) ),
            'destination_url'  => esc_url_raw( wp_unslash( $_POST['destination_url'] ?? '' ) ),
            'http_method'      => sanitize_text_field( $_POST['http_method'] ?? 'POST' ),
            'headers'          => wp_json_encode( $headers ),
            'payload_template' => wp_unslash( $_POST['payload_template'] ?? '' ),
            'connector_type'   => sanitize_key( $_POST['connector_type'] ?? 'custom' ),
            'status'           => sanitize_key( $_POST['rule_status'] ?? 'active' ),
        );

        // Validate required fields.
        if ( empty( $data['name'] ) || empty( $data['trigger_event'] ) || empty( $data['destination_url'] ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=whc-rule-editor&error=missing_fields' . ( $rule_id ? '&rule_id=' . $rule_id : '' ) ) );
            exit;
        }

        if ( $rule_id > 0 ) {
            WHC_Database::update_rule( $rule_id, $data );
        } else {
            $rule_id = WHC_Database::insert_rule( $data );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=whc-rule-editor&rule_id=' . $rule_id . '&saved=1' ) );
        exit;
    }

    /**
     * Render the editor page.
     */
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;
        $rule    = $rule_id ? WHC_Database::get_rule( $rule_id ) : null;
        $is_edit = (bool) $rule;

        // Defaults for new rule.
        $name             = $rule ? $rule->name : '';
        $trigger_event    = $rule ? $rule->trigger_event : '';
        $custom_hook      = $rule ? $rule->custom_hook : '';
        $destination_url  = $rule ? $rule->destination_url : '';
        $http_method      = $rule ? $rule->http_method : 'POST';
        $headers          = $rule ? json_decode( $rule->headers, true ) : array( 'Content-Type' => 'application/json' );
        $payload_template = $rule ? $rule->payload_template : $this->get_default_payload();
        $connector_type   = $rule ? $rule->connector_type : 'custom';
        $status           = $rule ? $rule->status : 'active';

        if ( ! is_array( $headers ) ) {
            $headers = array( 'Content-Type' => 'application/json' );
        }

        $triggers  = WHC_Dispatcher::get_trigger_labels();
        $tags      = WHC_Merge_Tags::get_available_tags();

        ?>
        <div class="wrap">
            <h1><?php echo $is_edit ? esc_html__( 'Edit Webhook Rule', 'wp-webhook-connector' ) : esc_html__( 'Add New Webhook Rule', 'wp-webhook-connector' ); ?></h1>

            <?php if ( isset( $_GET['saved'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rule saved successfully!', 'wp-webhook-connector' ); ?></p></div>
            <?php endif; ?>

            <?php if ( isset( $_GET['error'] ) ) : ?>
                <div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Please fill in all required fields.', 'wp-webhook-connector' ); ?></p></div>
            <?php endif; ?>

            <form method="post" id="whc-rule-form">
                <?php wp_nonce_field( 'whc_save_rule', 'whc_rule_nonce' ); ?>
                <input type="hidden" name="whc_save_rule" value="1" />
                <?php if ( $rule_id ) : ?>
                    <input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule_id ); ?>" />
                <?php endif; ?>

                <div class="whc-editor-layout">
                    <!-- Main Column -->
                    <div class="whc-editor-main">

                        <!-- Rule Name -->
                        <div class="whc-field-group">
                            <label for="rule_name"><?php esc_html_e( 'Rule Name', 'wp-webhook-connector' ); ?> <span class="required">*</span></label>
                            <input type="text" id="rule_name" name="rule_name" value="<?php echo esc_attr( $name ); ?>"
                                   class="regular-text" placeholder="e.g., Notify Slack on new post" required />
                        </div>

                        <!-- Connector Template -->
                        <div class="whc-field-group">
                            <label for="connector_type"><?php esc_html_e( 'Quick Setup (Connector Template)', 'wp-webhook-connector' ); ?></label>
                            <select id="connector_type" name="connector_type">
                                <option value="custom" <?php selected( $connector_type, 'custom' ); ?>>📝 Custom — Manual configuration</option>
                                <option value="slack" <?php selected( $connector_type, 'slack' ); ?>>💬 Slack</option>
                                <option value="discord" <?php selected( $connector_type, 'discord' ); ?>>🎮 Discord</option>
                                <option value="n8n" <?php selected( $connector_type, 'n8n' ); ?>>⚡ n8n</option>
                                <option value="make" <?php selected( $connector_type, 'make' ); ?>>🔧 Make.com</option>
                            </select>
                            <p class="description" id="whc-connector-hint"></p>
                        </div>

                        <!-- Trigger Event -->
                        <div class="whc-field-group">
                            <label for="trigger_event"><?php esc_html_e( 'Trigger Event', 'wp-webhook-connector' ); ?> <span class="required">*</span></label>
                            <select id="trigger_event" name="trigger_event" required>
                                <option value=""><?php esc_html_e( '— Select an event —', 'wp-webhook-connector' ); ?></option>
                                <?php foreach ( $triggers as $value => $label ) : ?>
                                    <?php
                                    // Mark WooCommerce triggers if WC is not active.
                                    $disabled = ( strpos( $value, 'wc_' ) === 0 && ! class_exists( 'WooCommerce' ) );
                                    $suffix   = $disabled ? ' (WooCommerce required)' : '';
                                    ?>
                                    <option value="<?php echo esc_attr( $value ); ?>"
                                        <?php selected( $trigger_event, $value ); ?>
                                        <?php echo $disabled ? 'disabled' : ''; ?>>
                                        <?php echo esc_html( $label . $suffix ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Custom Hook (conditional) -->
                        <div class="whc-field-group" id="whc-custom-hook-field" style="<?php echo 'custom_hook' === $trigger_event ? '' : 'display:none;'; ?>">
                            <label for="custom_hook"><?php esc_html_e( 'Custom WordPress Action Hook', 'wp-webhook-connector' ); ?></label>
                            <input type="text" id="custom_hook" name="custom_hook" value="<?php echo esc_attr( $custom_hook ); ?>"
                                   class="regular-text" placeholder="e.g., wpcf7_mail_sent" />
                            <p class="description"><?php esc_html_e( 'Enter any valid WordPress action hook name.', 'wp-webhook-connector' ); ?></p>
                        </div>

                        <!-- Destination URL -->
                        <div class="whc-field-group">
                            <label for="destination_url"><?php esc_html_e( 'Destination URL', 'wp-webhook-connector' ); ?> <span class="required">*</span></label>
                            <input type="url" id="destination_url" name="destination_url" value="<?php echo esc_attr( $destination_url ); ?>"
                                   class="large-text" placeholder="https://hooks.slack.com/services/..." required />
                        </div>

                        <!-- HTTP Method -->
                        <div class="whc-field-group">
                            <label for="http_method"><?php esc_html_e( 'HTTP Method', 'wp-webhook-connector' ); ?></label>
                            <select id="http_method" name="http_method" class="small-text">
                                <?php foreach ( array( 'POST', 'PUT', 'PATCH', 'GET' ) as $method ) : ?>
                                    <option value="<?php echo esc_attr( $method ); ?>" <?php selected( $http_method, $method ); ?>><?php echo esc_html( $method ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Custom Headers -->
                        <div class="whc-field-group">
                            <label><?php esc_html_e( 'Custom Headers', 'wp-webhook-connector' ); ?></label>
                            <div id="whc-headers-container">
                                <?php foreach ( $headers as $key => $value ) : ?>
                                    <div class="whc-header-row">
                                        <input type="text" name="header_key[]" value="<?php echo esc_attr( $key ); ?>" placeholder="Header name" class="regular-text" />
                                        <input type="text" name="header_value[]" value="<?php echo esc_attr( $value ); ?>" placeholder="Header value" class="regular-text" />
                                        <button type="button" class="button whc-remove-header">✕</button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="button" id="whc-add-header"><?php esc_html_e( '+ Add Header', 'wp-webhook-connector' ); ?></button>
                        </div>

                        <!-- Payload Template -->
                        <div class="whc-field-group">
                            <label for="payload_template"><?php esc_html_e( 'Payload Template (JSON)', 'wp-webhook-connector' ); ?></label>
                            <textarea id="payload_template" name="payload_template" rows="14" class="large-text code"><?php echo esc_textarea( $payload_template ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Use merge tags like {post_title}, {user_email}, etc. See reference panel on the right.', 'wp-webhook-connector' ); ?></p>
                        </div>

                        <!-- Status -->
                        <div class="whc-field-group">
                            <label for="rule_status"><?php esc_html_e( 'Status', 'wp-webhook-connector' ); ?></label>
                            <select id="rule_status" name="rule_status">
                                <option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'wp-webhook-connector' ); ?></option>
                                <option value="inactive" <?php selected( $status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'wp-webhook-connector' ); ?></option>
                            </select>
                        </div>

                        <!-- Actions -->
                        <div class="whc-editor-actions">
                            <?php submit_button( $is_edit ? __( 'Update Rule', 'wp-webhook-connector' ) : __( 'Save Rule', 'wp-webhook-connector' ), 'primary', 'submit', false ); ?>

                            <?php if ( $is_edit ) : ?>
                                <button type="button" class="button whc-test-btn" id="whc-test-webhook" data-rule-id="<?php echo esc_attr( $rule_id ); ?>">
                                    🚀 <?php esc_html_e( 'Send Test Webhook', 'wp-webhook-connector' ); ?>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Test Result -->
                        <div id="whc-test-result" style="display:none;"></div>
                    </div>

                    <!-- Sidebar: Merge Tags Reference -->
                    <div class="whc-editor-sidebar">
                        <div class="whc-sidebar-panel">
                            <h3>🏷️ <?php esc_html_e( 'Merge Tags Reference', 'wp-webhook-connector' ); ?></h3>
                            <p class="description"><?php esc_html_e( 'Click a tag to copy it. Use these in the payload template.', 'wp-webhook-connector' ); ?></p>

                            <?php foreach ( $tags as $category => $category_tags ) : ?>
                                <h4><?php echo esc_html( $category ); ?></h4>
                                <div class="whc-tag-list">
                                    <?php foreach ( $category_tags as $tag => $desc ) : ?>
                                        <div class="whc-tag-item" data-tag="<?php echo esc_attr( $tag ); ?>" title="<?php echo esc_attr( $desc ); ?>">
                                            <code><?php echo esc_html( $tag ); ?></code>
                                            <small><?php echo esc_html( $desc ); ?></small>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <?php
    }

    /**
     * Default payload template for new rules.
     */
    private function get_default_payload() {
        return "{\n  \"event\": \"{site_name} — New Event\",\n  \"title\": \"{post_title}\",\n  \"url\": \"{post_url}\",\n  \"author\": \"{post_author}\",\n  \"date\": \"{date}\"\n}";
    }

    /**
     * Connector template definitions.
     * Passed to JavaScript for pre-filling form fields.
     */
    public static function get_connector_templates() {
        return array(
            'slack' => array(
                'url_hint' => 'https://hooks.slack.com/services/T00000000/B00000000/XXXXXXXXXXXXXXXX',
                'payload'  => "{\n  \"text\": \"📢 *{post_title}*\",\n  \"blocks\": [\n    {\n      \"type\": \"section\",\n      \"text\": {\n        \"type\": \"mrkdwn\",\n        \"text\": \"*{post_title}*\\n{post_excerpt}\\n<{post_url}|Read More>\"\n      }\n    },\n    {\n      \"type\": \"context\",\n      \"elements\": [\n        {\n          \"type\": \"mrkdwn\",\n          \"text\": \"By {post_author} | {date}\"\n        }\n      ]\n    }\n  ]\n}",
                'hint'     => 'Create an Incoming Webhook in your Slack workspace: Apps → Incoming Webhooks → Add to Slack.',
            ),
            'discord' => array(
                'url_hint' => 'https://discord.com/api/webhooks/000000000000/XXXXXXXXXXXXXXXX',
                'payload'  => "{\n  \"content\": \"New post published!\",\n  \"embeds\": [\n    {\n      \"title\": \"{post_title}\",\n      \"description\": \"{post_excerpt}\",\n      \"url\": \"{post_url}\",\n      \"color\": 2456831,\n      \"footer\": {\n        \"text\": \"By {post_author} | {site_name}\"\n      },\n      \"timestamp\": \"{date}\"\n    }\n  ]\n}",
                'hint'     => 'In Discord: Server Settings → Integrations → Webhooks → New Webhook → Copy URL.',
            ),
            'n8n' => array(
                'url_hint' => 'https://your-n8n.example.com/webhook/your-webhook-id',
                'payload'  => "{\n  \"event_type\": \"post_published\",\n  \"site\": \"{site_name}\",\n  \"data\": {\n    \"id\": \"{post_id}\",\n    \"title\": \"{post_title}\",\n    \"url\": \"{post_url}\",\n    \"excerpt\": \"{post_excerpt}\",\n    \"author\": \"{post_author}\",\n    \"categories\": \"{post_categories}\",\n    \"tags\": \"{post_tags}\"\n  },\n  \"timestamp\": \"{timestamp}\"\n}",
                'hint'     => 'In n8n: Add a Webhook trigger node → Copy the Test or Production URL.',
            ),
            'make' => array(
                'url_hint' => 'https://hook.make.com/xxxxxxxxxxxxxxxxxxxxxxxx',
                'payload'  => "{\n  \"source\": \"{site_name}\",\n  \"event\": \"post_published\",\n  \"post_id\": \"{post_id}\",\n  \"title\": \"{post_title}\",\n  \"url\": \"{post_url}\",\n  \"excerpt\": \"{post_excerpt}\",\n  \"author\": \"{post_author}\",\n  \"author_email\": \"{post_author_email}\",\n  \"date\": \"{date}\"\n}",
                'hint'     => 'In Make.com: Create a scenario → Add Custom Webhook trigger → Copy the URL.',
            ),
            'custom' => array(
                'url_hint' => '',
                'payload'  => "{\n  \"event\": \"{site_name} — New Event\",\n  \"title\": \"{post_title}\",\n  \"url\": \"{post_url}\",\n  \"author\": \"{post_author}\",\n  \"date\": \"{date}\"\n}",
                'hint'     => '',
            ),
        );
    }
}