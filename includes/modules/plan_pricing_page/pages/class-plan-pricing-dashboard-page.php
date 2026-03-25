<?php
/**
 * Pricing table admin dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\plan_pricing_page\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\plan_pricing_page\PricingTableRenderer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PlanPricingDashboardPage extends BasePage {

    private PricingTableRenderer $renderer;

    public function __construct( Plugin $plugin, PricingTableRenderer $renderer ) {
        $this->renderer = $renderer;
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $plans         = ( new PlansTable() )->find_where( [], 300, 0 );
        $active_plans  = array_values( array_filter( $plans, static fn( array $plan ): bool => ! empty( $plan['is_active'] ) ) );
        $intervals     = [];
        $preview_html  = $this->renderer->render(
            [
                'billing'    => 'monthly,annual',
                'show_title' => 'no',
            ]
        );

        foreach ( $active_plans as $plan ) {
            $intervals[ (string) ( $plan['billing_interval'] ?? 'month' ) ] = true;
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-pricing-table-dashboard',
            'page_slug' => 'pricing-table-dashboard',
            'class'     => 'subscriptionpro-pricing-dashboard subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Pricing Table', 'subscriptionpro' ),
                'subtitle' => __( 'Publish a plan comparison page using your existing billing plans, interval toggles, and checkout handoff metadata.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-table-cells-large',
                'actions'  => [
                    $this->create_url_button( __( 'Manage Plans', 'subscriptionpro' ), $this->get_page_url( 'plans' ), 'primary', 'fa-solid fa-cubes-stacked' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'Pricing Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Plans', 'subscriptionpro' ), 'value' => count( $plans ), 'icon' => 'fa-solid fa-cubes-stacked', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Plans', 'subscriptionpro' ), 'value' => count( $active_plans ), 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Billing Intervals', 'subscriptionpro' ), 'value' => count( $intervals ), 'icon' => 'fa-solid fa-repeat', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Shortcode', 'subscriptionpro' ), 'value' => '[subscriptionpro_pricing_table]', 'icon' => 'fa-solid fa-code', 'class' => 'secondary' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'usage' => [
                            'title' => __( 'Usage', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-code',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Publish Shortcode', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-rocket',
                                    'data'  => [
                                        [ 'type' => 'text', 'name' => 'pricing_shortcode_default', 'label' => __( 'Default Shortcode', 'subscriptionpro' ), 'value' => '[subscriptionpro_pricing_table]', 'readonly' => true ],
                                        [
                                            'type'  => 'list',
                                            'items' => [
                                                [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Add the shortcode to any page or landing section where you want your pricing grid to appear.', 'subscriptionpro' ) ],
                                                [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use the `plans` attribute to limit output to specific plan slugs in the exact order you want.', 'subscriptionpro' ) ],
                                                [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use the `billing` attribute to expose a period toggle like monthly and annual when both plan intervals exist.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Shortcode Examples', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-wand-magic-sparkles',
                                    'data'  => [
                                        [ 'type' => 'text', 'name' => 'pricing_shortcode_example_primary', 'label' => __( 'Comparison Example', 'subscriptionpro' ), 'value' => '[subscriptionpro_pricing_table plans="starter,business,enterprise" billing="monthly,annual" highlight="business" columns="3"]', 'readonly' => true ],
                                        [ 'type' => 'text', 'name' => 'pricing_shortcode_example_annual', 'label' => __( 'Annual Example', 'subscriptionpro' ), 'value' => '[subscriptionpro_pricing_table plans="agency-yearly,enterprise-yearly" billing="annual" columns="2"]', 'readonly' => true ],
                                    ],
                                ],
                            ],
                        ],
                        'preview' => [
                            'title' => __( 'Preview', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-eye',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Active Pricing Preview', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-table-columns',
                                    'data'  => [
                                        [
                                            'type' => 'html',
                                            'content' => $preview_html,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
