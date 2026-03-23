<?php
/**
 * Merge Tags System.
 *
 * Defines available placeholder tags, provides sample data
 * for testing, and replaces tags in payload templates with
 * real context data at dispatch time.
 *
 * @package WP_Webhook_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WHC_Merge_Tags {

    /**
     * Get all available merge tags grouped by category.
     *
     * @return array Category => array of tags with descriptions.
     */
    public static function get_available_tags() {
        $tags = array(
            'Site' => array(
                '{site_name}' => 'Website name',
                '{site_url}'  => 'Website URL',
                '{timestamp}' => 'Unix timestamp',
                '{date}'      => 'Current date (Y-m-d H:i:s)',
            ),
            'Post / Page' => array(
                '{post_id}'         => 'Post ID',
                '{post_title}'      => 'Post title',
                '{post_url}'        => 'Post permalink',
                '{post_excerpt}'    => 'Post excerpt',
                '{post_content}'    => 'Post content (plain text, trimmed)',
                '{post_author}'     => 'Author display name',
                '{post_author_email}' => 'Author email',
                '{post_date}'       => 'Post publish date',
                '{post_type}'       => 'Post type (post, page, etc.)',
                '{post_status}'     => 'Post status',
                '{post_categories}' => 'Comma-separated categories',
                '{post_tags}'       => 'Comma-separated tags',
                '{post_thumbnail}'  => 'Featured image URL',
            ),
            'User' => array(
                '{user_id}'           => 'User ID',
                '{user_login}'        => 'Username',
                '{user_email}'        => 'User email',
                '{user_display_name}' => 'Display name',
                '{user_role}'         => 'User role',
            ),
            'Comment' => array(
                '{comment_id}'      => 'Comment ID',
                '{comment_author}'  => 'Comment author name',
                '{comment_email}'   => 'Comment author email',
                '{comment_content}' => 'Comment text',
                '{comment_post}'    => 'Title of the commented post',
            ),
        );

        // WooCommerce tags — only show if WooCommerce is active.
        if ( class_exists( 'WooCommerce' ) ) {
            $tags['WooCommerce'] = array(
                '{order_id}'        => 'Order ID',
                '{order_total}'     => 'Order total',
                '{order_status}'    => 'Order status',
                '{order_currency}'  => 'Order currency',
                '{customer_name}'   => 'Customer full name',
                '{customer_email}'  => 'Customer email',
                '{product_name}'    => 'Product name (low stock)',
                '{product_stock}'   => 'Current stock quantity',
            );
        }

        return $tags;
    }

    /**
     * Get sample data for test webhook payloads.
     *
     * @return array Tag => sample value.
     */
    public static function get_sample_data() {
        $user = wp_get_current_user();

        return array(
            '{site_name}'         => get_bloginfo( 'name' ),
            '{site_url}'          => home_url(),
            '{timestamp}'         => time(),
            '{date}'              => current_time( 'Y-m-d H:i:s' ),
            '{post_id}'           => '42',
            '{post_title}'        => 'Sample Post Title',
            '{post_url}'          => home_url( '/sample-post/' ),
            '{post_excerpt}'      => 'This is a sample post excerpt for testing.',
            '{post_content}'      => 'This is the sample content of the post used for webhook testing.',
            '{post_author}'       => $user->display_name ?: 'Admin',
            '{post_author_email}' => $user->user_email ?: 'admin@example.com',
            '{post_date}'         => current_time( 'Y-m-d H:i:s' ),
            '{post_type}'         => 'post',
            '{post_status}'       => 'publish',
            '{post_categories}'   => 'News, Updates',
            '{post_tags}'         => 'sample, test, webhook',
            '{post_thumbnail}'    => 'https://via.placeholder.com/800x400',
            '{user_id}'           => (string) ( $user->ID ?: '1' ),
            '{user_login}'        => $user->user_login ?: 'admin',
            '{user_email}'        => $user->user_email ?: 'admin@example.com',
            '{user_display_name}' => $user->display_name ?: 'Admin',
            '{user_role}'         => $user->roles ? implode( ', ', $user->roles ) : 'administrator',
            '{comment_id}'        => '7',
            '{comment_author}'    => 'Jane Doe',
            '{comment_email}'     => 'jane@example.com',
            '{comment_content}'   => 'This is a sample comment for testing.',
            '{comment_post}'      => 'Sample Post Title',
            '{order_id}'          => '1001',
            '{order_total}'       => '149.99',
            '{order_status}'      => 'processing',
            '{order_currency}'    => 'USD',
            '{customer_name}'     => 'John Smith',
            '{customer_email}'    => 'john@example.com',
            '{product_name}'      => 'Sample Product',
            '{product_stock}'     => '3',
        );
    }

    /**
     * Replace merge tags in a template string with actual values.
     *
     * @param string $template Template string containing {tags}.
     * @param array  $context  Associative array of tag => value.
     * @return string Template with tags replaced.
     */
    public static function replace( $template, $context ) {
        // Merge site-level tags that are always available.
        $defaults = array(
            '{site_name}' => get_bloginfo( 'name' ),
            '{site_url}'  => home_url(),
            '{timestamp}' => time(),
            '{date}'      => current_time( 'Y-m-d H:i:s' ),
        );

        $context = array_merge( $defaults, $context );

        foreach ( $context as $tag => $value ) {
            $template = str_replace( $tag, $value, $template );
        }

        // Remove any unreplaced tags.
        $template = preg_replace( '/\{[a-z_]+\}/', '', $template );

        return $template;
    }
}