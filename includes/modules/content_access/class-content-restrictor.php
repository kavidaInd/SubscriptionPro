<?php
/**
 * Content restriction runtime.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\content_access\db\AccessMessagesTable;
use SubscriptionPro\modules\content_access\db\AccessRulesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ContentRestrictor {

    private Plugin $plugin;

    private AccessRuleEvaluator $evaluator;

    private AccessRulesTable $rules_table;

    private AccessMessagesTable $messages_table;

    private PlansTable $plans_table;

    public function __construct( Plugin $plugin, AccessRuleEvaluator $evaluator ) {
        $this->plugin         = $plugin;
        $this->evaluator      = $evaluator;
        $this->rules_table    = new AccessRulesTable();
        $this->messages_table = new AccessMessagesTable();
        $this->plans_table    = new PlansTable();
    }

    public function restrict_content( string $content, int $post_id = 0 ): string {
        if ( is_admin() || ! $this->plugin->settings->get_option( 'content_access_enabled', true ) ) {
            return $content;
        }

        $post_id = $post_id > 0 ? $post_id : (int) get_the_ID();

        if ( $post_id <= 0 ) {
            return $content;
        }

        $post = get_post( $post_id );

        if ( ! $post ) {
            return $content;
        }

        if ( $this->evaluator->can_access( $post_id, (string) $post->post_type, get_current_user_id() ) ) {
            return $content;
        }

        $rule = $this->get_primary_rule( $post_id, (string) $post->post_type );

        if ( ! $rule ) {
            return $content;
        }

        $restriction_type = (string) ( $rule['restriction_type'] ?? 'full' );

        if ( 'excerpt_only' === $restriction_type ) {
            return wpautop( get_the_excerpt( $post_id ) );
        }

        if ( 'teaser' === $restriction_type ) {
            $teaser_length = (int) ( $rule['teaser_length'] ?? $this->plugin->settings->get_option( 'content_access_default_teaser_length', 220 ) );
            $teaser        = mb_substr( wp_strip_all_tags( $content ), 0, max( 0, $teaser_length ) );

            return wpautop( $teaser . '...' ) . $this->render_cta_block( $rule );
        }

        return $this->render_cta_block( $rule );
    }

    public function maybe_redirect_for_full_restriction( int $post_id ): void {
        if ( $post_id <= 0 || ! $this->plugin->settings->get_option( 'content_access_enabled', true ) ) {
            return;
        }

        $post = get_post( $post_id );

        if ( ! $post || $this->evaluator->can_access( $post_id, (string) $post->post_type, get_current_user_id() ) ) {
            return;
        }

        $rule = $this->get_primary_rule( $post_id, (string) $post->post_type );

        if ( ! $rule || 'full' !== (string) ( $rule['restriction_type'] ?? 'full' ) ) {
            return;
        }

        $redirect_url = (string) ( $rule['redirect_url'] ?? '' );

        if ( '' === $redirect_url ) {
            return;
        }

        wp_safe_redirect( esc_url_raw( $redirect_url ) );
        exit;
    }

    public function exclude_restricted_posts_from_query( \WP_Query $query ): void {
        if ( ! $this->plugin->settings->get_option( 'content_access_hide_from_archives', true ) ) {
            return;
        }

        $user_plan_ids = $this->evaluator->get_user_active_plan_ids( get_current_user_id() );
        $post_type = $query->get( 'post_type' );
        $post_type = is_array( $post_type ) ? reset( $post_type ) : $post_type;
        $post_type = $post_type ? sanitize_key( (string) $post_type ) : 'post';

        $rules = $this->rules_table->find_where(
            [
                'content_type' => $post_type,
                'is_active'    => 1,
            ],
            500,
            0
        );

        if ( empty( $rules ) ) {
            return;
        }

        $restricted_ids = [];

        foreach ( $rules as $rule ) {
            $required_plans = array_values( array_filter( array_map( 'absint', (array) ( $rule['plan_ids'] ?? [] ) ) ) );

            if ( empty( $required_plans ) || array_intersect( $required_plans, $user_plan_ids ) ) {
                continue;
            }

            foreach ( (array) ( $rule['content_ids'] ?? [] ) as $content_id ) {
                $restricted_ids[] = (int) $content_id;
            }
        }

        if ( empty( $restricted_ids ) ) {
            return;
        }

        $existing = (array) $query->get( 'post__not_in', [] );
        $query->set( 'post__not_in', array_values( array_unique( array_merge( $existing, array_filter( $restricted_ids ) ) ) ) );
    }

    public function render_gate_for_plans( array $plan_ids, array $attributes = [], string $content = '' ): string {
        $user_id = get_current_user_id();

        if ( $user_id > 0 && array_intersect( $plan_ids, $this->evaluator->get_user_active_plan_ids( $user_id ) ) ) {
            return do_shortcode( $content );
        }

        $rule = [
            'plan_ids'             => $plan_ids,
            'message_template_id'  => (int) ( $attributes['message_template_id'] ?? 0 ),
            'restriction_type'     => sanitize_key( (string) ( $attributes['restriction_type'] ?? 'full' ) ),
            'redirect_url'         => esc_url_raw( (string) ( $attributes['redirect_url'] ?? '' ) ),
            'teaser_length'        => (int) ( $attributes['teaser_length'] ?? 220 ),
        ];

        return $this->render_cta_block( $rule );
    }

    public function render_cta_block( array $rule ): string {
        $template_id = (int) ( $rule['message_template_id'] ?? $this->plugin->settings->get_option( 'content_access_default_message_template', 0 ) );
        $template    = $template_id > 0 ? $this->messages_table->find( $template_id ) : null;
        $plan_ids    = array_values( array_filter( array_map( 'absint', (array) ( $rule['plan_ids'] ?? [] ) ) ) );
        $first_plan  = ! empty( $plan_ids ) ? $this->plans_table->find( $plan_ids[0] ) : null;
        $cta_url     = (string) ( $template['cta_button_url'] ?? '' );
        $metadata    = is_array( $rule['metadata'] ?? null ) ? $rule['metadata'] : [];
        $drip_delay  = isset( $metadata['drip_delay_days'] ) ? max( 0, (int) $metadata['drip_delay_days'] ) : 0;

        if ( '' === $cta_url ) {
            $cta_url = (string) ( $rule['redirect_url'] ?? $this->plugin->settings->get_option( 'content_access_logged_out_redirect_url', wp_login_url( get_permalink() ) ) );
        }

        $variables = [
            '{{plan_name}}' => (string) ( $first_plan['name'] ?? __( 'Subscriber Plan', 'subscriptionpro' ) ),
            '{{price}}'     => isset( $first_plan['price'] ) ? number_format_i18n( (float) $first_plan['price'], 2 ) : '0.00',
            '{{cta_url}}'   => esc_url( $cta_url ),
        ];

        $body_html = ! empty( $template['body_html'] )
            ? (string) $template['body_html']
            : '<div class="subscriptionpro-content-access-message"><h3>' . esc_html__( 'This content is reserved for subscribers', 'subscriptionpro' ) . '</h3><p>' . esc_html__( 'Upgrade your access to unlock the full article and premium resources.', 'subscriptionpro' ) . '</p><p><a class="subscriptionpro-content-access-button" href="{{cta_url}}">' . esc_html__( 'View Plans', 'subscriptionpro' ) . '</a></p></div>';

        $rendered_html = str_replace( array_keys( $variables ), array_values( $variables ), $body_html );
        $cta_label     = ! empty( $template['cta_button_text'] ) ? (string) $template['cta_button_text'] : __( 'View Plans', 'subscriptionpro' );

        if ( false === strpos( $rendered_html, 'subscriptionpro-content-access-button' ) && '' !== $cta_url ) {
            $rendered_html .= '<p><a class="subscriptionpro-content-access-button" href="' . esc_url( $cta_url ) . '">' . esc_html( $cta_label ) . '</a></p>';
        }

        if ( $drip_delay > 0 && false === strpos( $rendered_html, 'subscriptionpro-content-access-drip-note' ) ) {
            $rendered_html .= '<p class="subscriptionpro-content-access-drip-note">' . esc_html(
                sprintf(
                    /* translators: %d: number of days after subscription start */
                    _n(
                        'This content unlocks %d day after your qualifying subscription starts.',
                        'This content unlocks %d days after your qualifying subscription starts.',
                        $drip_delay,
                        'subscriptionpro'
                    ),
                    $drip_delay
                )
            ) . '</p>';
        }

        return '<div class="subscriptionpro-content-access-wrap">' . wp_kses_post( $rendered_html ) . '</div>';
    }

    private function get_primary_rule( int $post_id, string $post_type ): ?array {
        $rules = $this->evaluator->get_matching_rules( $post_id, $post_type );

        return $rules[0] ?? null;
    }
}
