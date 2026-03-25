<?php
/**
 * Content gate block registration and rendering.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\content_access\blocks;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\content_access\AccessRuleEvaluator;
use SubscriptionPro\modules\content_access\ContentRestrictor;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ContentGateBlock {

    private Plugin $plugin;

    private AccessRuleEvaluator $evaluator;

    private ContentRestrictor $restrictor;

    public function __construct( Plugin $plugin, AccessRuleEvaluator $evaluator, ContentRestrictor $restrictor ) {
        $this->plugin     = $plugin;
        $this->evaluator  = $evaluator;
        $this->restrictor = $restrictor;
    }

    public function register(): void {
        $block_json = __DIR__ . '/content-gate/block.json';

        register_block_type(
            $block_json,
            [
                'render_callback' => [ $this, 'render_block' ],
            ]
        );
    }

    public function render_block( array $attributes = [], string $content = '', \WP_Block $block = null ): string {
        unset( $block );

        $plan_ids = array_values( array_filter( array_map( 'absint', (array) ( $attributes['required_plan_ids'] ?? [] ) ) ) );

        return $this->restrictor->render_gate_for_plans( $plan_ids, $attributes, $content );
    }

    public function render_shortcode( array $atts, string $content = '' ): string {
        $atts = shortcode_atts(
            [
                'plans'               => '',
                'message_template_id' => 0,
                'restriction_type'    => 'full',
                'redirect_url'        => '',
                'teaser_length'       => 220,
            ],
            $atts,
            'subscriptionpro_gate'
        );

        $plan_ids = [];

        foreach ( array_filter( array_map( 'trim', explode( ',', (string) $atts['plans'] ) ) ) as $slug ) {
            $plan = $this->find_plan_by_slug( $slug );
            if ( $plan ) {
                $plan_ids[] = (int) $plan['id'];
            }
        }

        return $this->restrictor->render_gate_for_plans(
            $plan_ids,
            [
                'message_template_id' => (int) $atts['message_template_id'],
                'restriction_type'    => sanitize_key( (string) $atts['restriction_type'] ),
                'redirect_url'        => esc_url_raw( (string) $atts['redirect_url'] ),
                'teaser_length'       => (int) $atts['teaser_length'],
            ],
            $content
        );
    }

    private function find_plan_by_slug( string $slug ): ?array {
        $plans = $this->plugin->modules->get_db_tables()->get_table( 'plans' );

        if ( ! $plans || ! method_exists( $plans, 'find_where' ) ) {
            return null;
        }

        $rows = $plans->find_where( [ 'slug' => sanitize_title( $slug ) ], 1, 0 );

        return $rows[0] ?? null;
    }
}
