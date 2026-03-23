<?php
/**
 * Webhook Dispatcher.
 *
 * Registers WordPress hooks based on active rules, collects
 * context data when events fire, replaces merge tags, sends
 * HTTP requests, and logs every delivery attempt.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WHC_Dispatcher {

    /** @var array Active rules grouped by trigger event. */
    private $rules_by_trigger = array();

    /** @var array Tracks dispatched combinations to prevent duplicates. */
    private $dispatched = array();

    public function __construct() {
        add_action( 'init', array( $this, 'register_hooks' ), 99 );
    }

    /**
     * Trigger labels for the UI.
     */
    public static function get_trigger_labels() {
        $labels = array(
            'post_published'   => __( 'Post Published', 'wp-webhook-connector' ),
            'post_updated'     => __( 'Post Updated', 'wp-webhook-connector' ),
            'post_trashed'     => __( 'Post Trashed', 'wp-webhook-connector' ),
            'user_registered'  => __( 'User Registered', 'wp-webhook-connector' ),
            'user_login'       => __( 'User Login', 'wp-webhook-connector' ),
            'login_failed'     => __( 'Failed Login Attempt', 'wp-webhook-connector' ),
            'comment_posted'   => __( 'Comment Posted', 'wp-webhook-connector' ),
            'custom_hook'      => __( 'Custom Hook (any action)', 'wp-webhook-connector' ),
        );

        // WooCommerce triggers.
        if ( class_exists( 'WooCommerce' ) ) {
            $labels['wc_order_placed']         = __( 'WooCommerce: Order Placed', 'wp-webhook-connector' );
            $labels['wc_order_status_changed']  = __( 'WooCommerce: Order Status Changed', 'wp-webhook-connector' );
            $labels['wc_product_low_stock']     = __( 'WooCommerce: Product Low Stock', 'wp-webhook-connector' );
        }

        return $labels;
    }

    /**
     * Register WordPress hooks based on active rules.
     */
    public function register_hooks() {
        if ( ! is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            // Also register on frontend/REST — webhooks should fire everywhere.
        }

        $rules = WHC_Database::get_rules( array( 'status' => 'active' ) );

        if ( empty( $rules ) ) {
            return;
        }

        // Group rules by trigger.
        foreach ( $rules as $rule ) {
            $trigger = $rule->trigger_event;
            if ( ! isset( $this->rules_by_trigger[ $trigger ] ) ) {
                $this->rules_by_trigger[ $trigger ] = array();
            }
            $this->rules_by_trigger[ $trigger ][] = $rule;
        }

        // Hook map: trigger => array(hook_name, num_args).
        $hook_map = array(
            'post_published'  => array( 'transition_post_status', 3 ),
            'post_updated'    => array( 'post_updated', 3 ),
            'post_trashed'    => array( 'wp_trash_post', 1 ),
            'user_registered' => array( 'user_register', 1 ),
            'user_login'      => array( 'wp_login', 2 ),
            'login_failed'    => array( 'wp_login_failed', 1 ),
            'comment_posted'  => array( 'wp_insert_comment', 2 ),
        );

        // WooCommerce hooks.
        if ( class_exists( 'WooCommerce' ) ) {
            $hook_map['wc_order_placed']        = array( 'woocommerce_new_order', 1 );
            $hook_map['wc_order_status_changed'] = array( 'woocommerce_order_status_changed', 4 );
            $hook_map['wc_product_low_stock']    = array( 'woocommerce_low_stock', 1 );
        }

        // Register predefined hooks.
        foreach ( $this->rules_by_trigger as $trigger => $trigger_rules ) {
            if ( 'custom_hook' === $trigger ) {
                continue; // Handled below.
            }

            if ( isset( $hook_map[ $trigger ] ) ) {
                $hook_name = $hook_map[ $trigger ][0];
                $num_args  = $hook_map[ $trigger ][1];

                add_action( $hook_name, function () use ( $trigger ) {
                    $this->handle_trigger( $trigger, func_get_args() );
                }, 99, $num_args );
            }
        }

        // Register custom hooks.
        if ( isset( $this->rules_by_trigger['custom_hook'] ) ) {
            foreach ( $this->rules_by_trigger['custom_hook'] as $rule ) {
                if ( ! empty( $rule->custom_hook ) ) {
                    $hook = sanitize_text_field( $rule->custom_hook );
                    add_action( $hook, function () use ( $rule ) {
                        $context = array(
                            '{site_name}' => get_bloginfo( 'name' ),
                            '{site_url}'  => home_url(),
                            '{date}'      => current_time( 'Y-m-d H:i:s' ),
                            '{timestamp}' => time(),
                        );
                        $this->dispatch( $rule, $context );
                    }, 99, 5 );
                }
            }
        }
    }

    /**
     * Handle a trigger event — collect context, dispatch all matching rules.
     */
    private function handle_trigger( $trigger, $args ) {
        $context = $this->collect_context( $trigger, $args );

        if ( false === $context ) {
            return; // Event doesn't match (e.g., not actually publishing).
        }

        $rules = isset( $this->rules_by_trigger[ $trigger ] ) ? $this->rules_by_trigger[ $trigger ] : array();

        foreach ( $rules as $rule ) {
            // Prevent duplicate dispatches in the same request.
            $key = $rule->id . '_' . $trigger;
            if ( isset( $this->dispatched[ $key ] ) ) {
                continue;
            }
            $this->dispatched[ $key ] = true;

            $this->dispatch( $rule, $context );
        }
    }

    /**
     * Collect context data based on the trigger type.
     *
     * @return array|false Context array or false if event doesn't qualify.
     */
    private function collect_context( $trigger, $args ) {
        switch ( $trigger ) {
            case 'post_published':
                // transition_post_status: $new_status, $old_status, $post
                $new = $args[0]; $old = $args[1]; $post = $args[2];
                if ( 'publish' !== $new || 'publish' === $old ) { return false; }
                if ( wp_is_post_revision( $post->ID ) ) { return false; }
                return $this->get_post_context( $post );

            case 'post_updated':
                // post_updated: $post_id, $post_after, $post_before
                $post = $args[1]; $before = $args[2];
                if ( wp_is_post_revision( $post->ID ) ) { return false; }
                if ( $before->post_status !== 'publish' || $post->post_status !== 'publish' ) { return false; }
                return $this->get_post_context( $post );

            case 'post_trashed':
                $post = get_post( $args[0] );
                return $post ? $this->get_post_context( $post ) : false;

            case 'user_registered':
                $user = get_userdata( $args[0] );
                return $user ? $this->get_user_context( $user ) : false;

            case 'user_login':
                $user = $args[1];
                return $this->get_user_context( $user );

            case 'login_failed':
                return array(
                    '{user_login}'        => sanitize_text_field( $args[0] ),
                    '{user_email}'        => '',
                    '{user_display_name}' => sanitize_text_field( $args[0] ),
                    '{user_id}'           => '0',
                    '{user_role}'         => 'unknown',
                );

            case 'comment_posted':
                $comment = get_comment( $args[0] );
                if ( ! $comment ) { return false; }
                $post = get_post( $comment->comment_post_ID );
                $context = $post ? $this->get_post_context( $post ) : array();
                $context['{comment_id}']      = $comment->comment_ID;
                $context['{comment_author}']   = $comment->comment_author;
                $context['{comment_email}']    = $comment->comment_author_email;
                $context['{comment_content}']  = wp_strip_all_tags( $comment->comment_content );
                $context['{comment_post}']     = $post ? $post->post_title : '';
                return $context;

            case 'wc_order_placed':
                return $this->get_order_context( $args[0] );

            case 'wc_order_status_changed':
                $context = $this->get_order_context( $args[0] );
                if ( $context ) {
                    $context['{order_status}'] = isset( $args[3] ) ? $args[3] : '';
                }
                return $context;

            case 'wc_product_low_stock':
                $product = $args[0];
                return array(
                    '{product_name}'  => $product->get_name(),
                    '{product_stock}' => $product->get_stock_quantity(),
                    '{post_id}'       => $product->get_id(),
                    '{post_title}'    => $product->get_name(),
                    '{post_url}'      => get_permalink( $product->get_id() ),
                );
        }

        return false;
    }

    private function get_post_context( $post ) {
        $cats = get_the_category( $post->ID );
        $tags = get_the_tags( $post->ID );
        $thumb = get_the_post_thumbnail_url( $post->ID, 'large' );
        $author = get_userdata( $post->post_author );

        return array(
            '{post_id}'           => $post->ID,
            '{post_title}'        => $post->post_title,
            '{post_url}'          => get_permalink( $post->ID ),
            '{post_excerpt}'      => wp_trim_words( $post->post_excerpt ?: $post->post_content, 30 ),
            '{post_content}'      => wp_trim_words( wp_strip_all_tags( $post->post_content ), 100 ),
            '{post_author}'       => $author ? $author->display_name : '',
            '{post_author_email}' => $author ? $author->user_email : '',
            '{post_date}'         => get_the_date( 'Y-m-d H:i:s', $post->ID ),
            '{post_type}'         => $post->post_type,
            '{post_status}'       => $post->post_status,
            '{post_categories}'   => $cats ? implode( ', ', wp_list_pluck( $cats, 'name' ) ) : '',
            '{post_tags}'         => ( $tags && ! is_wp_error( $tags ) ) ? implode( ', ', wp_list_pluck( $tags, 'name' ) ) : '',
            '{post_thumbnail}'    => $thumb ?: '',
        );
    }

    private function get_user_context( $user ) {
        return array(
            '{user_id}'           => $user->ID,
            '{user_login}'        => $user->user_login,
            '{user_email}'        => $user->user_email,
            '{user_display_name}' => $user->display_name,
            '{user_role}'         => implode( ', ', $user->roles ),
        );
    }

    private function get_order_context( $order_id ) {
        if ( ! function_exists( 'wc_get_order' ) ) { return false; }
        $order = wc_get_order( $order_id );
        if ( ! $order ) { return false; }

        return array(
            '{order_id}'        => $order->get_id(),
            '{order_total}'     => $order->get_total(),
            '{order_status}'    => $order->get_status(),
            '{order_currency}'  => $order->get_currency(),
            '{customer_name}'   => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
            '{customer_email}'  => $order->get_billing_email(),
        );
    }

    /**
     * Dispatch a webhook — replace merge tags, send HTTP request, log result.
     *
     * @param object $rule    The rule object from the database.
     * @param array  $context Merge tag values.
     */
    public function dispatch( $rule, $context ) {
        $payload = WHC_Merge_Tags::replace( $rule->payload_template, $context );
        $headers = json_decode( $rule->headers, true );

        if ( ! is_array( $headers ) ) {
            $headers = array( 'Content-Type' => 'application/json' );
        }

        $start = microtime( true );

        $request_args = array(
            'method'  => strtoupper( $rule->http_method ?: 'POST' ),
            'timeout' => 15,
            'headers' => $headers,
            'body'    => $payload,
        );

        $response     = wp_remote_request( $rule->destination_url, $request_args );
        $duration_ms  = round( ( microtime( true ) - $start ) * 1000 );

        // Prepare log entry.
        $log_data = array(
            'rule_id'          => $rule->id,
            'rule_name'        => $rule->name,
            'trigger_event'    => $rule->trigger_event,
            'destination_url'  => $rule->destination_url,
            'request_headers'  => wp_json_encode( $headers ),
            'request_payload'  => $payload,
            'duration_ms'      => $duration_ms,
        );

        if ( is_wp_error( $response ) ) {
            $log_data['status']        = 'failed';
            $log_data['response_code'] = 0;
            $log_data['response_body'] = '';
            $log_data['error_message'] = $response->get_error_message();
        } else {
            $code = wp_remote_retrieve_response_code( $response );
            $body = wp_remote_retrieve_body( $response );

            $log_data['response_code'] = $code;
            $log_data['response_body'] = mb_substr( $body, 0, 2000 );
            $log_data['status']        = ( $code >= 200 && $code < 300 ) ? 'success' : 'failed';
            $log_data['error_message'] = ( $code >= 400 ) ? 'HTTP ' . $code : '';
        }

        WHC_Database::insert_log( $log_data );

        return $log_data;
    }

    /**
     * Send a test webhook with sample data (called by AJAX handler).
     */
    public function send_test( $rule ) {
        $sample_context = WHC_Merge_Tags::get_sample_data();
        return $this->dispatch( $rule, $sample_context );
    }
}