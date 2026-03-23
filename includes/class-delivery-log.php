<?php
/**
 * Delivery Log Page + List Table.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List Table for webhook delivery logs.
 */
class WHC_Log_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( array(
            'singular' => 'log',
            'plural'   => 'logs',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        return array(
            'created_at'   => __( 'Date & Time', 'wp-webhook-connector' ),
            'rule_name'    => __( 'Rule', 'wp-webhook-connector' ),
            'trigger_event' => __( 'Trigger', 'wp-webhook-connector' ),
            'destination'  => __( 'Destination', 'wp-webhook-connector' ),
            'status'       => __( 'Status', 'wp-webhook-connector' ),
            'response_code' => __( 'Code', 'wp-webhook-connector' ),
            'duration_ms'  => __( 'Duration', 'wp-webhook-connector' ),
            'actions'      => __( 'Actions', 'wp-webhook-connector' ),
        );
    }

    public function get_sortable_columns() {
        return array(
            'created_at'    => array( 'created_at', true ),
            'rule_name'     => array( 'rule_name', false ),
            'status'        => array( 'status', false ),
            'response_code' => array( 'response_code', false ),
        );
    }

    public function column_created_at( $item ) {
        $ts  = strtotime( $item->created_at );
        $ago = human_time_diff( $ts, current_time( 'timestamp' ) );
        return sprintf(
            '<span title="%s">%s</span><br><small>%s ago</small>',
            esc_attr( $item->created_at ),
            esc_html( wp_date( 'M j, g:i a', $ts ) ),
            esc_html( $ago )
        );
    }

    public function column_rule_name( $item ) {
        $rule = WHC_Database::get_rule( $item->rule_id );
        if ( $rule ) {
            $url = admin_url( 'admin.php?page=whc-rule-editor&rule_id=' . $rule->id );
            return '<a href="' . esc_url( $url ) . '">' . esc_html( $item->rule_name ) . '</a>';
        }
        return esc_html( $item->rule_name ) . ' <small>(deleted)</small>';
    }

    public function column_trigger_event( $item ) {
        $labels = WHC_Dispatcher::get_trigger_labels();
        $label  = isset( $labels[ $item->trigger_event ] ) ? $labels[ $item->trigger_event ] : $item->trigger_event;
        return '<span class="whc-trigger-badge">' . esc_html( $label ) . '</span>';
    }

    public function column_destination( $item ) {
        $host = wp_parse_url( $item->destination_url, PHP_URL_HOST );
        return '<code>' . esc_html( $host ?: $item->destination_url ) . '</code>';
    }

    public function column_status( $item ) {
        return sprintf(
            '<span class="whc-badge whc-badge-%s">%s</span>',
            esc_attr( $item->status ),
            esc_html( ucfirst( $item->status ) )
        );
    }

    public function column_response_code( $item ) {
        $code  = (int) $item->response_code;
        $class = $code >= 200 && $code < 300 ? 'whc-code-success' : 'whc-code-error';
        return $code > 0
            ? '<span class="' . esc_attr( $class ) . '">' . esc_html( $code ) . '</span>'
            : '<span class="whc-muted">—</span>';
    }

    public function column_duration_ms( $item ) {
        return $item->duration_ms > 0
            ? esc_html( $item->duration_ms ) . 'ms'
            : '<span class="whc-muted">—</span>';
    }

    public function column_actions( $item ) {
        $detail_btn = sprintf(
            '<button type="button" class="button button-small whc-view-detail" data-log-id="%d" data-payload="%s" data-response="%s" data-error="%s" data-headers="%s">%s</button>',
            $item->id,
            esc_attr( $item->request_payload ),
            esc_attr( $item->response_body ),
            esc_attr( $item->error_message ),
            esc_attr( $item->request_headers ),
            esc_html__( 'Details', 'wp-webhook-connector' )
        );

        $retry_btn = '';
        if ( 'failed' === $item->status ) {
            $retry_btn = sprintf(
                ' <button type="button" class="button button-small whc-retry-btn" data-log-id="%d">%s</button>',
                $item->id,
                esc_html__( 'Retry', 'wp-webhook-connector' )
            );
        }

        return $detail_btn . $retry_btn;
    }

    public function extra_tablenav( $which ) {
        if ( 'top' !== $which ) { return; }

        $rules   = WHC_Database::get_rules();
        $cur_rule   = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : '';
        $cur_status = isset( $_GET['log_status'] ) ? sanitize_text_field( wp_unslash( $_GET['log_status'] ) ) : '';

        echo '<div class="alignleft actions whc-log-filters">';

        echo '<select name="rule_id">';
        echo '<option value="">' . esc_html__( 'All Rules', 'wp-webhook-connector' ) . '</option>';
        foreach ( $rules as $rule ) {
            printf( '<option value="%d" %s>%s</option>', $rule->id, selected( $cur_rule, $rule->id, false ), esc_html( $rule->name ) );
        }
        echo '</select>';

        echo '<select name="log_status">';
        echo '<option value="">' . esc_html__( 'All Statuses', 'wp-webhook-connector' ) . '</option>';
        printf( '<option value="success" %s>%s</option>', selected( $cur_status, 'success', false ), esc_html__( 'Success', 'wp-webhook-connector' ) );
        printf( '<option value="failed" %s>%s</option>', selected( $cur_status, 'failed', false ), esc_html__( 'Failed', 'wp-webhook-connector' ) );
        echo '</select>';

        submit_button( __( 'Filter', 'wp-webhook-connector' ), '', 'filter_action', false );
        echo '</div>';
    }

    public function prepare_items() {
        $per_page = 30;

        $result = WHC_Database::get_logs( array(
            'per_page' => $per_page,
            'page'     => $this->get_pagenum(),
            'rule_id'  => isset( $_GET['rule_id'] ) ? sanitize_text_field( wp_unslash( $_GET['rule_id'] ) ) : '',
            'status'   => isset( $_GET['log_status'] ) ? sanitize_text_field( wp_unslash( $_GET['log_status'] ) ) : '',
            'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
            'orderby'  => isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'created_at',
            'order'    => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC',
        ) );

        $this->items = $result['items'];

        $this->set_pagination_args( array(
            'total_items' => $result['total'],
            'per_page'    => $per_page,
            'total_pages' => ceil( $result['total'] / $per_page ),
        ) );

        $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
    }
}

/**
 * Delivery Log Page.
 */
class WHC_Delivery_Log {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_submenu' ) );
    }

    public function add_submenu() {
        add_submenu_page(
            'whc-webhooks',
            __( 'Delivery Log', 'wp-webhook-connector' ),
            __( 'Delivery Log', 'wp-webhook-connector' ),
            'manage_options',
            'whc-delivery-log',
            array( $this, 'render_page' )
        );
    }

    public function render_page() {
        $table = new WHC_Log_List_Table();
        $table->prepare_items();

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Webhook Delivery Log', 'wp-webhook-connector' ); ?></h1>

            <div class="whc-table-wrapper">
                <form method="get">
                    <input type="hidden" name="page" value="whc-delivery-log" />
                    <?php
                    $table->search_box( __( 'Search Logs', 'wp-webhook-connector' ), 'whc_log_search' );
                    $table->display();
                    ?>
                </form>
            </div>

            <!-- Detail Modal -->
            <div id="whc-detail-modal" class="whc-modal" style="display:none;">
                <div class="whc-modal-content">
                    <div class="whc-modal-header">
                        <h3><?php esc_html_e( 'Delivery Details', 'wp-webhook-connector' ); ?></h3>
                        <button type="button" class="whc-modal-close">&times;</button>
                    </div>
                    <div class="whc-modal-body">
                        <h4><?php esc_html_e( 'Request Headers', 'wp-webhook-connector' ); ?></h4>
                        <pre id="whc-detail-headers"></pre>
                        <h4><?php esc_html_e( 'Request Payload', 'wp-webhook-connector' ); ?></h4>
                        <pre id="whc-detail-payload"></pre>
                        <h4><?php esc_html_e( 'Response Body', 'wp-webhook-connector' ); ?></h4>
                        <pre id="whc-detail-response"></pre>
                        <div id="whc-detail-error"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}