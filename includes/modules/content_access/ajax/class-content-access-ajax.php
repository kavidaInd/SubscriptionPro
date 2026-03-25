<?php
/**
 * Content access AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\ajax;

use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;
use SubscriptionPro\modules\core\AbstractAjaxHandler;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ContentAccessAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_save_access_rule'         => [ 'handler' => [ $this, 'handle_save_access_rule' ], 'cap' => 'manage_options' ],
                'subscriptionpro_toggle_access_rule'       => [ 'handler' => [ $this, 'handle_toggle_access_rule' ], 'cap' => 'manage_options' ],
                'subscriptionpro_search_access_content'    => [ 'handler' => [ $this, 'handle_search_access_content' ], 'cap' => 'manage_options' ],
                'subscriptionpro_save_access_message'      => [ 'handler' => [ $this, 'handle_save_access_message' ], 'cap' => 'manage_options' ],
                'subscriptionpro_preview_access_message'   => [ 'handler' => [ $this, 'handle_preview_access_message' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_save_access_rule(): void {
        $this->verify_cap( 'manage_options' );

        $rules   = new AccessRulesTable();
        $rule_id = isset( $_POST['rule_id'] ) ? absint( wp_unslash( (string) $_POST['rule_id'] ) ) : 0;
        $content_ids = isset( $_POST['content_ids'] ) ? wp_unslash( $_POST['content_ids'] ) : [];
        $plan_ids    = isset( $_POST['plan_ids'] ) ? wp_unslash( $_POST['plan_ids'] ) : [];

        if ( is_string( $content_ids ) ) {
            $content_ids = preg_split( '/[\s,]+/', $content_ids );
        }

        if ( is_string( $plan_ids ) ) {
            $plan_ids = preg_split( '/[\s,]+/', $plan_ids );
        }

        $existing_metadata = [];

        if ( $rule_id > 0 ) {
            $existing_rule = $rules->find( $rule_id );
            $existing_metadata = is_array( $existing_rule['metadata'] ?? null ) ? $existing_rule['metadata'] : [];
        }

        $data    = [
            'name'                => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
            'content_type'        => isset( $_POST['content_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['content_type'] ) ) : 'post',
            'content_ids'         => array_values( array_filter( array_map( 'absint', (array) $content_ids ) ) ),
            'plan_ids'            => array_values( array_filter( array_map( 'absint', (array) $plan_ids ) ) ),
            'restriction_type'    => isset( $_POST['restriction_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['restriction_type'] ) ) : 'full',
            'message_template_id' => isset( $_POST['message_template_id'] ) ? absint( wp_unslash( (string) $_POST['message_template_id'] ) ) : 0,
            'redirect_url'        => isset( $_POST['redirect_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['redirect_url'] ) ) : '',
            'teaser_length'       => isset( $_POST['teaser_length'] ) ? max( 0, (int) wp_unslash( (string) $_POST['teaser_length'] ) ) : 220,
            'priority'            => isset( $_POST['priority'] ) ? max( 0, (int) wp_unslash( (string) $_POST['priority'] ) ) : 10,
            'is_active'           => ! empty( $_POST['is_active'] ),
            'metadata'            => array_merge(
                $existing_metadata,
                [
                    'drip_delay_days' => isset( $_POST['drip_delay_days'] ) ? max( 0, (int) wp_unslash( (string) $_POST['drip_delay_days'] ) ) : 0,
                ]
            ),
            'updated_at'          => current_time( 'mysql' ),
        ];

        if ( $rule_id > 0 ) {
            $rules->update( $rule_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $rule_id            = (int) $rules->insert( $data );
        }

        $this->send_success(
            [
                'message'  => __( 'Access rule saved.', 'subscriptionpro' ),
                'rule_id'  => $rule_id,
                'redirect' => $this->get_admin_page_url( 'access-rules', [ 'rule_id' => $rule_id ] ),
            ]
        );
    }

    public function handle_toggle_access_rule(): void {
        $this->verify_cap( 'manage_options' );

        $rules   = new AccessRulesTable();
        $rule_id = isset( $_POST['rule_id'] ) ? absint( wp_unslash( (string) $_POST['rule_id'] ) ) : 0;
        $rule    = $rules->find( $rule_id );

        if ( ! $rule ) {
            $this->send_error( __( 'Access rule not found.', 'subscriptionpro' ), 404, 'rule_not_found' );
        }

        $rules->update(
            $rule_id,
            [
                'is_active'  => empty( $rule['is_active'] ) ? 1 : 0,
                'updated_at' => current_time( 'mysql' ),
            ]
        );

        $this->send_success(
            [
                'message' => __( 'Access rule status updated.', 'subscriptionpro' ),
                'active'  => empty( $rule['is_active'] ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_search_access_content(): void {
        $this->verify_cap( 'manage_options' );

        $search      = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['search'] ) ) : '';
        $content_type = isset( $_POST['content_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['content_type'] ) ) : 'any';

        $query = new \WP_Query(
            [
                'post_type'              => 'any' === $content_type ? 'any' : $content_type,
                'posts_per_page'         => 20,
                'post_status'            => [ 'publish', 'private', 'draft' ],
                's'                      => $search,
                'orderby'                => 'date',
                'order'                  => 'DESC',
                'ignore_sticky_posts'    => true,
                'cache_results'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'lazy_load_term_meta'    => false,
            ]
        );

        $results = [];

        foreach ( $query->posts as $post ) {
            $results[] = [
                'id'    => (int) $post->ID,
                'title' => html_entity_decode( get_the_title( $post ) ?: __( '(no title)', 'subscriptionpro' ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
                'type'  => (string) $post->post_type,
            ];
        }

        $this->send_success(
            [
                'message'        => __( 'Content search complete.', 'subscriptionpro' ),
                'items'          => $results,
                'update_target'  => [
                    'selector' => '[data-content-access-search-results]',
                    'content'  => $this->render_search_results( $results ),
                    'method'   => 'html',
                ],
            ]
        );
    }

    public function handle_save_access_message(): void {
        $this->verify_cap( 'manage_options' );

        $messages   = new AccessMessagesTable();
        $message_id = isset( $_POST['message_id'] ) ? absint( wp_unslash( (string) $_POST['message_id'] ) ) : 0;
        $data       = [
            'name'            => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
            'body_html'       => isset( $_POST['body_html'] ) ? wp_kses_post( wp_unslash( (string) $_POST['body_html'] ) ) : '',
            'cta_button_text' => isset( $_POST['cta_button_text'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cta_button_text'] ) ) : '',
            'cta_button_url'  => isset( $_POST['cta_button_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['cta_button_url'] ) ) : '',
            'is_active'       => ! empty( $_POST['is_active'] ),
            'updated_at'      => current_time( 'mysql' ),
        ];

        if ( $message_id > 0 ) {
            $messages->update( $message_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $message_id         = (int) $messages->insert( $data );
        }

        $this->send_success(
            [
                'message'    => __( 'Access message saved.', 'subscriptionpro' ),
                'message_id' => $message_id,
                'redirect'   => $this->get_admin_page_url( 'access-messages', [ 'message_id' => $message_id ] ),
            ]
        );
    }

    public function handle_preview_access_message(): void {
        $this->verify_cap( 'manage_options' );

        $body_html = isset( $_POST['body_html'] ) ? wp_kses_post( wp_unslash( (string) $_POST['body_html'] ) ) : '';
        $vars      = [
            '{{plan_name}}' => __( 'Pro Annual', 'subscriptionpro' ),
            '{{price}}'     => '199.00',
            '{{cta_url}}'   => esc_url( home_url( '/pricing/' ) ),
        ];

        $preview = str_replace( array_keys( $vars ), array_values( $vars ), $body_html );

        $this->send_success(
            [
                'message'       => __( 'Preview generated.', 'subscriptionpro' ),
                'html'          => $preview,
                'update_target' => [
                    'selector' => '[data-content-access-preview-frame]',
                    'content'  => $preview,
                    'method'   => 'html',
                ],
            ]
        );
    }

    private function get_admin_page_url( string $page, array $params = [] ): string {
        return add_query_arg(
            array_merge( [ 'page' => 'subscriptionpro-dashboard', 'ug_page' => $page ], $params ),
            admin_url( 'admin.php' )
        );
    }

    private function render_search_results( array $results ): string {
        if ( empty( $results ) ) {
            return '<div class="subscriptionpro-content-access-search-empty">' . esc_html__( 'No matching content found.', 'subscriptionpro' ) . '</div>';
        }

        $items = '';

        foreach ( $results as $item ) {
            $items .= sprintf(
                '<button type="button" class="subscriptionpro-content-access-search-result" data-content-id="%1$d"><strong>#%1$d</strong> %2$s<span>%3$s</span></button>',
                (int) ( $item['id'] ?? 0 ),
                esc_html( (string) ( $item['title'] ?? '' ) ),
                esc_html( (string) ( $item['type'] ?? '' ) )
            );
        }

        return $items;
    }
}
