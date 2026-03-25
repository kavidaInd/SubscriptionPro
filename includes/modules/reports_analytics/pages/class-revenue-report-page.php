<?php
/**
 * Revenue report page.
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

class RevenueReportPage extends BasePage {

    private MetricsCalculator $calculator;

    public function __construct( Plugin $plugin, MetricsCalculator $calculator ) {
        $this->calculator = $calculator;
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'reports_analytics' );
        $start = isset( $_GET['report_start'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['report_start'] ) ) : gmdate( 'Y-m-01' );
        $end   = isset( $_GET['report_end'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['report_end'] ) ) : gmdate( 'Y-m-t' );
        $plans  = [];
        $rows     = [];
        $total    = 0.0;
        $refunds  = 0.0;
        $net      = 0.0;

        if ( $preview_mode ) {
            $plans = [
                [ 'name' => 'Starter Monthly', 'gross' => 9400.00, 'refunds' => 220.00, 'net' => 9180.00 ],
                [ 'name' => 'Growth Annual', 'gross' => 18400.00, 'refunds' => 0.00, 'net' => 18400.00 ],
                [ 'name' => 'Agency', 'gross' => 12850.00, 'refunds' => 640.00, 'net' => 12210.00 ],
            ];
        } else {
            $start_dt = new \DateTime( $start . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
            $end_dt   = new \DateTime( $end . ' 23:59:59', new \DateTimeZone( 'UTC' ) );
            $plans    = $this->calculator->get_revenue_by_plan( $start_dt, $end_dt );
        }

        foreach ( $plans as $plan ) {
            $rows[] = [
                'plan'    => esc_html( (string) $plan['name'] ),
                'gross'   => esc_html( number_format_i18n( (float) $plan['gross'], 2 ) ),
                'refunds' => esc_html( number_format_i18n( (float) $plan['refunds'], 2 ) ),
                'net'     => esc_html( number_format_i18n( (float) $plan['net'], 2 ) ),
            ];

            $total   += (float) $plan['gross'];
            $refunds += (float) $plan['refunds'];
            $net     += (float) $plan['net'];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-revenue-report',
            'page_slug' => 'revenue-report',
            'class'     => 'subscriptionpro-reports-analytics-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Revenue Report', 'subscriptionpro' ),
                'subtitle' => __( 'Revenue by plan across a selected date range, including refunds and net outcome.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-money-bill-trend-up',
                'actions'  => $preview_mode ? [] : [
                    $this->create_url_button( __( 'Export CSV', 'subscriptionpro' ), $this->get_export_url( 'csv', $start, $end ), 'secondary', 'fa-solid fa-file-csv' ),
                    $this->create_url_button( __( 'Export JSON', 'subscriptionpro' ), $this->get_export_url( 'json', $start, $end ), 'secondary', 'fa-solid fa-file-code' ),
                ],
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'This revenue report is showing sample data. Upgrade your license to unlock live revenue reporting and exports.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Export Window', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-calendar-range',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Current Date Range', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-filter',
                            'data'  => [
                                [
                                    'type'    => 'grid',
                                    'columns' => 12,
                                    'gap'     => '16px',
                                    'items'   => [
                                        [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Start Date', 'subscriptionpro' ), 'value' => $start, 'icon' => 'fa-solid fa-calendar-day', 'class' => 'info' ] ],
                                        [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'End Date', 'subscriptionpro' ), 'value' => $end, 'icon' => 'fa-solid fa-calendar-check', 'class' => 'info' ] ],
                                        [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Rows Included', 'subscriptionpro' ), 'value' => count( $rows ), 'icon' => 'fa-solid fa-table-list', 'class' => 'success' ] ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Revenue Summary', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Gross Revenue', 'subscriptionpro' ), 'value' => round( $total, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-sack-dollar', 'class' => 'success' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Refunds', 'subscriptionpro' ), 'value' => round( $refunds, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-receipt', 'class' => 'warning' ] ],
                                [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Net Revenue', 'subscriptionpro' ), 'value' => round( $net, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-chart-line', 'class' => 'info' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Plan Breakdown', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
                    'data'  => [
                        [
                            'type'  => 'card',
                            'title' => __( 'Revenue by Plan', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-layer-group',
                            'data'  => [
                                [
                                    'type'        => 'data-table',
                                    'id'          => 'subscriptionpro-revenue-report-table',
                                    'columns'     => [
                                        'plan'    => [ 'title' => __( 'Plan', 'subscriptionpro' ) ],
                                        'gross'   => [ 'title' => __( 'Gross', 'subscriptionpro' ) ],
                                        'refunds' => [ 'title' => __( 'Refunds', 'subscriptionpro' ) ],
                                        'net'     => [ 'title' => __( 'Net', 'subscriptionpro' ) ],
                                    ],
                                    'data'        => $rows,
                                    'searchable'  => false,
                                    'pagination'  => [ 'enabled' => false ],
                                    'empty_state' => [ 'title' => __( 'No paid invoices were found in this range.', 'subscriptionpro' ) ],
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

    private function get_export_url( string $format, string $start, string $end ): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'page'                           => 'subscriptionpro-dashboard',
                    'ug_page'                        => 'revenue-report',
                    'report_start'                   => $start,
                    'report_end'                     => $end,
                    'subscriptionpro_revenue_export' => $format,
                ],
                admin_url( 'admin.php' )
            ),
            'subscriptionpro_revenue_export'
        );
    }
}
