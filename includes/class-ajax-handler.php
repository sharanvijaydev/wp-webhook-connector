<?php
/**
 * AJAX Handler — Test, Toggle, Retry.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WHC_Ajax_Handler {

    public function __construct() {
        add_action( 'wp_ajax_whc_test_webhook', array( $this, 'test_webhook' ) );
        add_action( 'wp_ajax_whc_toggle_rule', array( $this, 'toggle_rule' ) );
        add_action( 'wp_ajax_whc_retry_delivery', array( $this, 'retry_delivery' ) );
    }

    private function verify() {
        if ( ! check_ajax_referer( 'whc_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Security check failed.' ), 403 );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
        }
    }

    /**
     * Send a test webhook with sample data.
     */
    public function test_webhook() {
        $this->verify();

        $rule_id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;
        $rule    = WHC_Database::get_rule( $rule_id );

        if ( ! $rule ) {
            wp_send_json_error( array( 'message' => 'Rule not found. Save the rule first.' ) );
        }

        $dispatcher = new WHC_Dispatcher();
        $result     = $dispatcher->send_test( $rule );

        if ( 'success' === $result['status'] ) {
            wp_send_json_success( array(
                'message'       => sprintf( 'Test successful! Response code: %d (%dms)', $result['response_code'], $result['duration_ms'] ),
                'response_code' => $result['response_code'],
                'response_body' => mb_substr( $result['response_body'], 0, 500 ),
                'duration_ms'   => $result['duration_ms'],
            ) );
        } else {
            wp_send_json_error( array(
                'message'       => 'Test failed: ' . $result['error_message'],
                'response_code' => $result['response_code'],
                'response_body' => mb_substr( $result['response_body'], 0, 500 ),
            ) );
        }
    }

    /**
     * Toggle rule active/inactive.
     */
    public function toggle_rule() {
        $this->verify();

        $rule_id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;

        if ( ! $rule_id ) {
            wp_send_json_error( array( 'message' => 'Invalid rule ID.' ) );
        }

        WHC_Database::toggle_rule( $rule_id );
        $rule = WHC_Database::get_rule( $rule_id );

        wp_send_json_success( array(
            'status'  => $rule->status,
            'message' => sprintf( 'Rule is now %s.', $rule->status ),
        ) );
    }

    /**
     * Retry a failed delivery.
     */
    public function retry_delivery() {
        $this->verify();

        $log_id = isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0;
        $log    = WHC_Database::get_log( $log_id );

        if ( ! $log ) {
            wp_send_json_error( array( 'message' => 'Log entry not found.' ) );
        }

        $rule = WHC_Database::get_rule( $log->rule_id );

        if ( ! $rule ) {
            wp_send_json_error( array( 'message' => 'Associated rule has been deleted.' ) );
        }

        // Re-send the original payload.
        $headers = json_decode( $log->request_headers, true );
        if ( ! is_array( $headers ) ) {
            $headers = array( 'Content-Type' => 'application/json' );
        }

        $start = microtime( true );

        $response = wp_remote_request( $log->destination_url, array(
            'method'  => strtoupper( $rule->http_method ?: 'POST' ),
            'timeout' => 15,
            'headers' => $headers,
            'body'    => $log->request_payload,
        ) );

        $duration = round( ( microtime( true ) - $start ) * 1000 );

        $retry_log = array(
            'rule_id'         => $rule->id,
            'rule_name'       => $rule->name . ' (retry)',
            'trigger_event'   => $log->trigger_event,
            'destination_url' => $log->destination_url,
            'request_headers' => $log->request_headers,
            'request_payload' => $log->request_payload,
            'duration_ms'     => $duration,
        );

        if ( is_wp_error( $response ) ) {
            $retry_log['status']        = 'failed';
            $retry_log['response_code'] = 0;
            $retry_log['error_message'] = $response->get_error_message();
            $retry_log['response_body'] = '';
            WHC_Database::insert_log( $retry_log );
            wp_send_json_error( array( 'message' => 'Retry failed: ' . $response->get_error_message() ) );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        $retry_log['response_code'] = $code;
        $retry_log['response_body'] = mb_substr( $body, 0, 2000 );
        $retry_log['status']        = ( $code >= 200 && $code < 300 ) ? 'success' : 'failed';
        $retry_log['error_message'] = ( $code >= 400 ) ? 'HTTP ' . $code : '';

        WHC_Database::insert_log( $retry_log );

        if ( 'success' === $retry_log['status'] ) {
            wp_send_json_success( array( 'message' => sprintf( 'Retry successful! Code: %d (%dms)', $code, $duration ) ) );
        } else {
            wp_send_json_error( array( 'message' => sprintf( 'Retry failed. Code: %d', $code ) ) );
        }
    }
}