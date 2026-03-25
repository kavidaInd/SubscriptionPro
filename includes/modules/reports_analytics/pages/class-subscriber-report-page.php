<?php
/**
 * Subscriber report page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\reports_analytics\MetricsCalculator;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriberReportPage extends BasePage {

    private MetricsCalculator $calculator;

    public function __construct( Plugin $plugin, MetricsCalculator $calculator ) {
        $this->calculator = $calculator;
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'reports_analytics' );
        $growth       = $preview_mode ? $this->preview_growth() : $this->calculator->get_subscriber_growth_series( 12 );
        $countries    = $preview_mode ? $this->preview_countries() : $this->calculator->get_country_distribution();
        $plans        = $preview_mode ? $this->preview_plans() : $this->calculator->get_revenue_by_plan();
        $country_rows = [];

        foreach ( $countries as $country => $count ) {
            $country_rows[] = [
                'country' => esc_html( (string) $country ),
                'count'   => esc_html( (string) (int) $count ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-subscriber-report',
            'page_slug' => 'subscriber-report',
            'class'     => 'subscriptionpro-reports-analytics-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Subscriber Report', 'subscriptionpro' ),
                'subtitle' => __( 'Monitor new versus cancelled subscribers, top plan revenue mix, and where subscribers are located.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-users',
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'These subscriber analytics are showing sample data. Upgrade your license to unlock live subscriber reporting.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Growth Trends', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 8,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Subscriber Growth', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-users',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'bar',
                                                'height'     => '300px',
                                                'labels'     => array_map( static fn( string $month ): string => gmdate( 'M Y', strtotime( $month . '-01' ) ), array_keys( $growth ) ),
                                                'datasets'   => [
                                                    [ 'label' => __( 'New', 'subscriptionpro' ), 'data' => array_column( $growth, 'new' ), 'backgroundColor' => [ '#20a464' ] ],
                                                    [ 'label' => __( 'Cancelled', 'subscriptionpro' ), 'data' => array_column( $growth, 'cancelled' ), 'backgroundColor' => [ '#f59e0b' ] ],
                                                    [ 'label' => __( 'Net', 'subscriptionpro' ), 'data' => array_column( $growth, 'net' ), 'backgroundColor' => [ '#1f7ae0' ] ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Top Plans by Revenue', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-pie',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'doughnut',
                                                'height'     => '300px',
                                                'labels'     => array_map( static fn( array $row ): string => (string) $row['name'], array_values( $plans ) ),
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Net Revenue', 'subscriptionpro' ),
                                                        'data'            => array_map( static fn( array $row ): float => (float) $row['net'], array_values( $plans ) ),
                                                        'backgroundColor' => [ '#1f7ae0', '#20a464', '#f59e0b', '#9b59b6', '#34495e', '#16a085' ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Country Distribution', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-earth-asia',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Subscriber Countries', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'        => 'data-table',
                                    'id'          => 'subscriptionpro-subscriber-country-table',
                                    'columns'     => [
                                        'country' => [ 'title' => __( 'Country', 'subscriptionpro' ) ],
                                        'count'   => [ 'title' => __( 'Subscribers', 'subscriptionpro' ) ],
                                    ],
                                    'data'        => $country_rows,
                                    'searchable'  => false,
                                    'pagination'  => [ 'enabled' => false ],
                                    'empty_state' => [ 'title' => __( 'No subscriber country data is available yet.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
                    ]
                )
            ),
        ];
    }

    private function preview_growth(): array {
        return [
            '2025-04' => [ 'new' => 42, 'cancelled' => 8, 'net' => 34 ],
            '2025-05' => [ 'new' => 55, 'cancelled' => 10, 'net' => 45 ],
            '2025-06' => [ 'new' => 61, 'cancelled' => 11, 'net' => 50 ],
            '2025-07' => [ 'new' => 70, 'cancelled' => 14, 'net' => 56 ],
            '2025-08' => [ 'new' => 74, 'cancelled' => 13, 'net' => 61 ],
            '2025-09' => [ 'new' => 88, 'cancelled' => 17, 'net' => 71 ],
        ];
    }

    private function preview_countries(): array {
        return [
            'United States' => 214,
            'India'         => 162,
            'United Kingdom'=> 89,
            'Germany'       => 64,
            'Canada'        => 51,
            'Australia'     => 37,
        ];
    }

    private function preview_plans(): array {
        return [
            [ 'name' => 'Starter', 'net' => 12840.00 ],
            [ 'name' => 'Growth', 'net' => 19220.00 ],
            [ 'name' => 'Agency', 'net' => 11350.00 ],
            [ 'name' => 'Enterprise', 'net' => 8450.00 ],
        ];
    }
}
