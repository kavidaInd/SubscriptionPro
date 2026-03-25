<?php
/**
 * Analytics dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\reports_analytics\MetricsCalculator;
use SubscriptionPro\modules\reports_analytics\RevenueForecaster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AnalyticsDashboardPage extends BasePage {

    private MetricsCalculator $calculator;

    private RevenueForecaster $forecaster;

    public function __construct( Plugin $plugin, MetricsCalculator $calculator, RevenueForecaster $forecaster ) {
        $this->calculator = $calculator;
        $this->forecaster = $forecaster;
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode  = $this->is_soft_gated_module_preview( 'reports_analytics' );
        $active_count  = 0;
        $forecast_rows = [];
        $analytics_notices = [];

        if ( $preview_mode ) {
            $mrr        = 18420.00;
            $arr        = $mrr * 12;
            $churn      = 0.032;
            $trial_conv = 0.284;
            $growth     = [
                '2026-01' => [ 'new' => 34, 'net' => 34 ],
                '2026-02' => [ 'new' => 41, 'net' => 37 ],
                '2026-03' => [ 'new' => 48, 'net' => 44 ],
            ];
            $revenue    = [
                '2025-10' => 9500,
                '2025-11' => 10800,
                '2025-12' => 12100,
                '2026-01' => 14350,
                '2026-02' => 16420,
                '2026-03' => 18420,
            ];
            $forecast   = [
                [ 'month' => 'Apr 2026', 'predicted_mrr' => 19600, 'lower' => 18400, 'upper' => 20800 ],
                [ 'month' => 'May 2026', 'predicted_mrr' => 20750, 'lower' => 19200, 'upper' => 22300 ],
                [ 'month' => 'Jun 2026', 'predicted_mrr' => 22100, 'lower' => 20100, 'upper' => 24100 ],
            ];
            $daily_heat = [
                '2026-03-01' => 450,
                '2026-03-05' => 620,
                '2026-03-09' => 310,
                '2026-03-13' => 880,
                '2026-03-17' => 540,
                '2026-03-21' => 720,
                '2026-03-25' => 910,
            ];
            $active_count = 115;
            $analytics_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'info',
                'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                'message'    => __( 'Charts and KPIs below use demo analytics data while this premium module is unlicensed. Activate Pro to unlock live revenue, churn, cohort, and forecast reporting.', 'subscriptionpro' ),
            ];
        } else {
            $now        = new \DateTime( 'now', new \DateTimeZone( 'UTC' ) );
            $mrr        = $this->calculator->calculate_mrr( $now );
            $arr        = $mrr * 12;
            $churn      = $this->calculator->calculate_churn_rate( new \DateTime( 'first day of this month 00:00:00', new \DateTimeZone( 'UTC' ) ), $now );
            $trial_conv = $this->calculator->calculate_trial_conversion_rate( new \DateTime( '-30 days', new \DateTimeZone( 'UTC' ) ), $now );
            $growth     = $this->calculator->get_subscriber_growth_series( 12 );
            $revenue    = $this->calculator->get_revenue_by_month( 12 );
            $forecast   = $this->forecaster->forecast_mrr( 6 );
            $daily_heat = $this->calculator->get_daily_revenue( 35 );

            foreach ( $growth as $month => $row ) {
                $active_count += (int) $row['net'];
                unset( $month );
            }
        }

        foreach ( $forecast as $row ) {
            $forecast_rows[] = [
                'month'     => esc_html( (string) ( $row['month'] ?? '' ) ),
                'predicted' => esc_html( number_format_i18n( (float) ( $row['predicted_mrr'] ?? 0 ), 2 ) ),
                'lower'     => esc_html( number_format_i18n( (float) ( $row['lower'] ?? 0 ), 2 ) ),
                'upper'     => esc_html( number_format_i18n( (float) ( $row['upper'] ?? 0 ), 2 ) ),
            ];
        }

        if ( empty( $revenue ) || array_sum( $revenue ) <= 0 ) {
            $analytics_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'warning',
                'title'      => __( 'Not Enough Revenue History Yet', 'subscriptionpro' ),
                'message'    => __( 'Forecasts and trend charts become more useful after a few paid invoices have been recorded. Right now this view is best used to validate the reporting pipeline.', 'subscriptionpro' ),
            ];
        } else {
            $analytics_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'info',
                'title'      => __( 'Forecast Band Uses Recent MRR History', 'subscriptionpro' ),
                'message'    => __( 'Predicted MRR is calculated from recent snapshots with a simple confidence band. Use it as an operational planning aid, not a guarantee.', 'subscriptionpro' ),
            ];
        }

        $heat_html = $this->render_heatmap( $daily_heat );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-analytics-dashboard',
            'page_slug' => 'analytics-dashboard',
            'class'     => 'subscriptionpro-reports-analytics-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Analytics Dashboard', 'subscriptionpro' ),
                'subtitle' => __( 'Track recurring revenue, churn, trial conversion, and forward-looking MRR from the same reporting workspace.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-chart-line',
                'actions'  => [
                    $this->create_url_button( __( 'Revenue Report', 'subscriptionpro' ), $this->get_page_url( 'revenue-report' ), 'secondary', 'fa-solid fa-money-bill-trend-up' ),
                    $this->create_url_button( __( 'Cohort Analysis', 'subscriptionpro' ), $this->get_page_url( 'cohort-analysis' ), 'secondary', 'fa-solid fa-table-cells' ),
                ],
            ],
            'data'      => $this->prepend_soft_gated_module_notice(
                'reports_analytics',
                __( 'Reports & Analytics', 'subscriptionpro' ),
                [
                    ...$analytics_notices,
                    [
                    'type'  => 'section',
                    'title' => __( 'KPI Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-gauge-high',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 2, 'component' => [ 'type' => 'stat-card', 'title' => __( 'MRR', 'subscriptionpro' ), 'value' => round( $mrr, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-chart-line', 'class' => 'info' ] ],
                                [ 'span' => 2, 'component' => [ 'type' => 'stat-card', 'title' => __( 'ARR', 'subscriptionpro' ), 'value' => round( $arr, 2 ), 'format' => 'currency', 'icon' => 'fa-solid fa-sack-dollar', 'class' => 'success' ] ],
                                [ 'span' => 2, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Subscribers', 'subscriptionpro' ), 'value' => $active_count, 'icon' => 'fa-solid fa-users', 'class' => 'secondary' ] ],
                                [ 'span' => 2, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Churn Rate', 'subscriptionpro' ), 'value' => round( $churn * 100, 2 ) . '%', 'icon' => 'fa-solid fa-arrow-trend-down', 'class' => 'warning' ] ],
                                [ 'span' => 2, 'component' => [ 'type' => 'stat-card', 'title' => __( 'New Today', 'subscriptionpro' ), 'value' => (int) ( end( $growth )['new'] ?? 0 ), 'icon' => 'fa-solid fa-user-plus', 'class' => 'info' ] ],
                                [ 'span' => 2, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Trial Conversion', 'subscriptionpro' ), 'value' => round( $trial_conv * 100, 2 ) . '%', 'icon' => 'fa-solid fa-person-circle-check', 'class' => 'success' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Trend Charts', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'MRR Trend', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-line',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'line',
                                                'height'     => '280px',
                                                'labels'     => array_map( static fn( string $month ): string => gmdate( 'M Y', strtotime( $month . '-01' ) ), array_keys( $revenue ) ),
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Revenue', 'subscriptionpro' ),
                                                        'data'            => array_values( $revenue ),
                                                        'borderColor'     => '#1f7ae0',
                                                        'backgroundColor' => 'rgba(31,122,224,0.12)',
                                                        'fill'            => true,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Forecasted MRR', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-wand-magic-sparkles',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'line',
                                                'height'     => '280px',
                                                'labels'     => array_column( $forecast, 'month' ),
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Predicted MRR', 'subscriptionpro' ),
                                                        'data'            => array_column( $forecast, 'predicted_mrr' ),
                                                        'borderColor'     => '#20a464',
                                                        'backgroundColor' => 'rgba(32,164,100,0.12)',
                                                        'fill'            => true,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 12,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Revenue Heatmap', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-fire',
                                        'data'  => [
                                            [
                                                'type'    => 'html',
                                                'content' => $heat_html,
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
                    'title' => __( 'Forecast Planner', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-calendar-check',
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
                                        'title' => __( 'Forecast Range', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-table-list',
                                        'data'  => [
                                            [
                                                'type'        => 'data-table',
                                                'id'          => 'subscriptionpro-analytics-forecast-table',
                                                'columns'     => [
                                                    'month'     => [ 'title' => __( 'Month', 'subscriptionpro' ) ],
                                                    'predicted' => [ 'title' => __( 'Predicted MRR', 'subscriptionpro' ) ],
                                                    'lower'     => [ 'title' => __( 'Lower Band', 'subscriptionpro' ) ],
                                                    'upper'     => [ 'title' => __( 'Upper Band', 'subscriptionpro' ) ],
                                                ],
                                                'data'        => $forecast_rows,
                                                'searchable'  => false,
                                                'pagination'  => [ 'enabled' => false ],
                                                'empty_state' => [
                                                    'title'       => __( 'Forecast data is not available yet.', 'subscriptionpro' ),
                                                    'description' => __( 'Once the snapshot job has enough revenue history, the forecast planner will show predicted MRR ranges here.', 'subscriptionpro' ),
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'How To Read This', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-compass-drafting',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Predicted MRR is the main regression output for each future month.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Lower and upper bands help your team plan conservatively when growth becomes noisy.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'If the band width keeps expanding, inspect churn, discounts, and late-payment behavior in billing.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    ],
                ]
            ),
        ];
    }

    private function render_heatmap( array $daily_heat ): string {
        $max = ! empty( $daily_heat ) ? max( $daily_heat ) : 0;
        ob_start();
        ?>
        <div class="subscriptionpro-revenue-heatmap">
            <?php foreach ( $daily_heat as $date => $revenue ) : ?>
                <?php $intensity = $max > 0 ? min( 1, $revenue / $max ) : 0; ?>
                <div class="subscriptionpro-revenue-heatmap__cell" style="--subscriptionpro-heat-intensity: <?php echo esc_attr( (string) $intensity ); ?>;">
                    <span class="subscriptionpro-revenue-heatmap__date"><?php echo esc_html( gmdate( 'M j', strtotime( $date ) ) ); ?></span>
                    <strong><?php echo esc_html( number_format_i18n( (float) $revenue, 2 ) ); ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}
