<?php
/**
 * Usage limits page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\PlansTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\usage_metering\db\UsageLimitsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageLimitsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $plans   = ( new PlansTable() )->find_where( [], 300, 0 );
        $limits  = ( new UsageLimitsTable() )->find_where( [], 500, 0 );
        $plan_options = [];
        $rows    = [];

        foreach ( $plans as $plan ) {
            $plan_options[] = [
                'value' => (int) $plan['id'],
                'label' => sprintf( '%s (%s)', (string) $plan['name'], (string) $plan['slug'] ),
            ];
        }

        foreach ( $limits as $limit ) {
            $plan_name = '';

            foreach ( $plans as $plan ) {
                if ( (int) $plan['id'] === (int) $limit['plan_id'] ) {
                    $plan_name = (string) $plan['name'];
                    break;
                }
            }

            $rows[] = [
                'plan'      => esc_html( $plan_name ),
                'metric'    => esc_html( ucwords( str_replace( '_', ' ', (string) $limit['metric_key'] ) ) ),
                'included'  => esc_html( (string) (int) $limit['included_quantity'] ),
                'overage'   => esc_html( number_format_i18n( (float) $limit['overage_unit_price'], 2 ) ),
                'soft'      => esc_html( (string) (int) $limit['soft_limit'] ),
                'hard'      => esc_html( (string) (int) $limit['hard_limit'] ),
                'reset'     => esc_html( ucwords( str_replace( '_', ' ', (string) $limit['reset_interval'] ) ) ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-usage-limits',
            'page_slug' => 'usage-limits',
            'class'     => 'subscriptionpro-usage-metering-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Usage Limits', 'subscriptionpro' ),
                'subtitle' => __( 'Define included quantities, overage rates, and soft or hard thresholds for each billable metric on every plan.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-ruler-combined',
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => __( 'Configure Limit', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-sliders',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Limit Editor', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-pen-to-square',
                                    'data'  => [
                                        [ 'type' => 'number', 'name' => 'usage_limit_id', 'label' => __( 'Existing Limit ID', 'subscriptionpro' ), 'value' => 0, 'min' => 0, 'step' => 1 ],
                                        [ 'type' => 'select', 'name' => 'plan_id', 'label' => __( 'Plan', 'subscriptionpro' ), 'value' => '', 'options' => $plan_options ],
                                        [ 'type' => 'text', 'name' => 'metric_key', 'label' => __( 'Metric Key', 'subscriptionpro' ), 'value' => '', 'description' => __( 'Use a stable machine key like api_calls, seats, or storage_gb.', 'subscriptionpro' ) ],
                                        [ 'type' => 'number', 'name' => 'included_quantity', 'label' => __( 'Included Quantity', 'subscriptionpro' ), 'value' => 0, 'step' => 1 ],
                                        [ 'type' => 'number', 'name' => 'overage_unit_price', 'label' => __( 'Overage Unit Price', 'subscriptionpro' ), 'value' => 0, 'step' => '0.01', 'min' => 0 ],
                                        [ 'type' => 'number', 'name' => 'soft_limit', 'label' => __( 'Soft Limit', 'subscriptionpro' ), 'value' => 0, 'step' => 1, 'description' => __( 'Set to 0 to disable warnings.', 'subscriptionpro' ) ],
                                        [ 'type' => 'number', 'name' => 'hard_limit', 'label' => __( 'Hard Limit', 'subscriptionpro' ), 'value' => 0, 'step' => 1, 'description' => __( 'Set to 0 when usage should continue and only bill overages.', 'subscriptionpro' ) ],
                                        [ 'type' => 'select', 'name' => 'reset_interval', 'label' => __( 'Reset Interval', 'subscriptionpro' ), 'value' => 'billing_period', 'options' => [ [ 'value' => 'billing_period', 'label' => __( 'Billing Period', 'subscriptionpro' ) ], [ 'value' => 'month', 'label' => __( 'Month', 'subscriptionpro' ) ], [ 'value' => 'year', 'label' => __( 'Year', 'subscriptionpro' ) ] ] ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Current Limits', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Plan Metric Registry', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-wave-square',
                                    'data'  => [
                                        [
                                            'type'        => 'data-table',
                                            'id'          => 'subscriptionpro-usage-limits-table',
                                            'columns'     => [
                                                'plan'     => [ 'title' => __( 'Plan', 'subscriptionpro' ) ],
                                                'metric'   => [ 'title' => __( 'Metric', 'subscriptionpro' ) ],
                                                'included' => [ 'title' => __( 'Included', 'subscriptionpro' ) ],
                                                'overage'  => [ 'title' => __( 'Overage Price', 'subscriptionpro' ) ],
                                                'soft'     => [ 'title' => __( 'Soft Limit', 'subscriptionpro' ) ],
                                                'hard'     => [ 'title' => __( 'Hard Limit', 'subscriptionpro' ) ],
                                                'reset'    => [ 'title' => __( 'Reset', 'subscriptionpro' ) ],
                                            ],
                                            'data'        => $rows,
                                            'searchable'  => false,
                                            'pagination'  => [ 'enabled' => false ],
                                            'empty_state' => [ 'title' => __( 'No usage limits exist yet.', 'subscriptionpro' ) ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-usage-limit-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_usage_limit',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Usage Limit', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
