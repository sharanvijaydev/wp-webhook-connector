<?php
/**
 * Database Layer — Two Custom Tables.
 *
 * {prefix}_whc_rules  — Stores webhook rules configuration.
 * {prefix}_whc_logs   — Stores delivery attempt history.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WHC_Database {

    public static function rules_table() {
        global $wpdb;
        return $wpdb->prefix . 'whc_rules';
    }

    public static function logs_table() {
        global $wpdb;
        return $wpdb->prefix . 'whc_logs';
    }

    /**
     * Create both tables via dbDelta.
     */
    public static function create_tables() {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        $rules_sql = "CREATE TABLE " . self::rules_table() . " (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            status VARCHAR(20) DEFAULT 'active',
            trigger_event VARCHAR(100) NOT NULL,
            custom_hook VARCHAR(255) DEFAULT '',
            destination_url TEXT NOT NULL,
            http_method VARCHAR(10) DEFAULT 'POST',
            headers TEXT DEFAULT '',
            payload_template TEXT DEFAULT '',
            connector_type VARCHAR(50) DEFAULT 'custom',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_trigger_event (trigger_event)
        ) {$charset};";

        $logs_sql = "CREATE TABLE " . self::logs_table() . " (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            rule_id BIGINT(20) UNSIGNED DEFAULT 0,
            rule_name VARCHAR(255) DEFAULT '',
            trigger_event VARCHAR(100) DEFAULT '',
            destination_url TEXT,
            request_headers TEXT,
            request_payload TEXT,
            response_code INT DEFAULT 0,
            response_body TEXT,
            status VARCHAR(20) DEFAULT 'pending',
            error_message TEXT DEFAULT '',
            duration_ms INT DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_rule_id (rule_id),
            KEY idx_status (status),
            KEY idx_created_at (created_at)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $rules_sql );
        dbDelta( $logs_sql );

        update_option( 'whc_db_version', '1.0.0' );
    }

    /* ------------------------------------------------------------------
     * Rules CRUD
     * ----------------------------------------------------------------*/

    public static function insert_rule( $data ) {
        global $wpdb;

        $data['created_at'] = current_time( 'mysql' );
        $data['updated_at'] = current_time( 'mysql' );

        $wpdb->insert( self::rules_table(), $data );
        return $wpdb->insert_id;
    }

    public static function update_rule( $id, $data ) {
        global $wpdb;

        $data['updated_at'] = current_time( 'mysql' );

        return $wpdb->update( self::rules_table(), $data, array( 'id' => absint( $id ) ) );
    }

    public static function get_rule( $id ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM " . self::rules_table() . " WHERE id = %d", absint( $id ) )
        );
    }

    public static function get_rules( $args = array() ) {
        global $wpdb;

        $table    = self::rules_table();
        $where    = array( '1=1' );
        $values   = array();

        if ( ! empty( $args['status'] ) ) {
            $where[]  = 'status = %s';
            $values[] = $args['status'];
        }

        if ( ! empty( $args['trigger_event'] ) ) {
            $where[]  = 'trigger_event = %s';
            $values[] = $args['trigger_event'];
        }

        $where_sql = implode( ' AND ', $where );
        $sql       = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC";

        if ( ! empty( $values ) ) {
            return $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
        }

        return $wpdb->get_results( $sql );
    }

    public static function delete_rule( $id ) {
        global $wpdb;

        $wpdb->delete( self::logs_table(), array( 'rule_id' => absint( $id ) ) );
        return $wpdb->delete( self::rules_table(), array( 'id' => absint( $id ) ) );
    }

    public static function toggle_rule( $id ) {
        global $wpdb;

        $rule = self::get_rule( $id );
        if ( ! $rule ) {
            return false;
        }

        $new_status = ( 'active' === $rule->status ) ? 'inactive' : 'active';
        return self::update_rule( $id, array( 'status' => $new_status ) );
    }

    public static function get_rules_count() {
        global $wpdb;
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::rules_table() );
    }

    public static function get_active_rules_count() {
        global $wpdb;
        return (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM " . self::rules_table() . " WHERE status = %s", 'active' )
        );
    }

    /* ------------------------------------------------------------------
     * Logs CRUD
     * ----------------------------------------------------------------*/

    public static function insert_log( $data ) {
        global $wpdb;

        $data['created_at'] = current_time( 'mysql' );
        $wpdb->insert( self::logs_table(), $data );
        return $wpdb->insert_id;
    }

    public static function get_log( $id ) {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM " . self::logs_table() . " WHERE id = %d", absint( $id ) )
        );
    }

    public static function get_logs( $args = array() ) {
        global $wpdb;

        $table = self::logs_table();

        $defaults = array(
            'per_page' => 30,
            'page'     => 1,
            'rule_id'  => '',
            'status'   => '',
            'search'   => '',
            'orderby'  => 'created_at',
            'order'    => 'DESC',
        );

        $args    = wp_parse_args( $args, $defaults );
        $where   = array( '1=1' );
        $values  = array();

        if ( ! empty( $args['rule_id'] ) ) {
            $where[]  = 'rule_id = %d';
            $values[] = absint( $args['rule_id'] );
        }

        if ( ! empty( $args['status'] ) ) {
            $where[]  = 'status = %s';
            $values[] = $args['status'];
        }

        if ( ! empty( $args['search'] ) ) {
            $like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where[]  = '(rule_name LIKE %s OR destination_url LIKE %s OR error_message LIKE %s)';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }

        $where_sql = implode( ' AND ', $where );

        $allowed_orderby = array( 'created_at', 'status', 'response_code', 'rule_name' );
        $orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
        $order           = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

        $per_page = absint( $args['per_page'] );
        $offset   = ( absint( $args['page'] ) - 1 ) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
        if ( ! empty( $values ) ) {
            $count_sql = $wpdb->prepare( $count_sql, $values );
        }
        $total = (int) $wpdb->get_var( $count_sql );

        $query_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
        $values[]  = $per_page;
        $values[]  = $offset;

        $items = $wpdb->get_results( $wpdb->prepare( $query_sql, $values ) );

        return array(
            'items' => $items ?: array(),
            'total' => $total,
        );
    }

    public static function get_log_stats() {
        global $wpdb;

        $table = self::logs_table();

        $total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        $success   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", 'success' ) );
        $failed    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", 'failed' ) );
        $rate      = $total > 0 ? round( ( $success / $total ) * 100, 1 ) : 0;

        $failed_24h = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE status = %s AND created_at >= %s",
            'failed',
            gmdate( 'Y-m-d H:i:s', strtotime( '-24 hours' ) )
        ) );

        return array(
            'total'      => $total,
            'success'    => $success,
            'failed'     => $failed,
            'rate'       => $rate,
            'failed_24h' => $failed_24h,
        );
    }

    public static function get_last_delivery( $rule_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::logs_table() . " WHERE rule_id = %d ORDER BY created_at DESC LIMIT 1",
            absint( $rule_id )
        ) );
    }
}