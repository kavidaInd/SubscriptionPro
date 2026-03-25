<?php
/**
 * Reports analytics module bootstrap.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\reports_analytics;

use SubscriptionPro\modules\billing_core\BillingCoreModule;
use SubscriptionPro\modules\core\AbstractModule;
use SubscriptionPro\modules\dashboard\DashboardRegistry;
use SubscriptionPro\modules\reports_analytics\pages\AnalyticsDashboardPage;
use SubscriptionPro\modules\reports_analytics\pages\CohortAnalysisPage;
use SubscriptionPro\modules\reports_analytics\pages\RevenueReportPage;
use SubscriptionPro\modules\reports_analytics\pages\SubscriberReportPage;
use SubscriptionPro\modules\reports_analytics\schema\ReportsAnalyticsSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReportsAnalyticsModule extends AbstractModule {

    private ?MetricsCalculator $calculator = null;

    private ?MetricsSnapshotJob $snapshot_job = null;

    private ?RevenueForecaster $forecaster = null;

    private ?AnalyticsDashboardPage $dashboard_page = null;

    private ?CohortAnalysisPage $cohort_page = null;

    private ?RevenueReportPage $revenue_report_page = null;

    private ?SubscriberReportPage $subscriber_report_page = null;

    public function get_id(): string {
        return 'reports_analytics';
    }

    public function boot(): void {
        $db_tables = $this->plugin->modules->get_db_tables();

        if ( $db_tables ) {
            $db_tables->register_schema( new ReportsAnalyticsSchema() );
        }

        add_action( BillingCoreModule::CRON_HOOK, [ $this->get_snapshot_job(), 'run' ] );
        add_action( 'admin_init', [ $this, 'handle_admin_requests' ] );
        add_action( 'subscriptionpro_register_admin_pages', [ $this, 'register_admin_pages' ], 225, 1 );
        add_action( 'subscriptionpro_after_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'subscriptionpro_dashboard_module_contribute_reports_analytics', [ $this, 'contribute_to_dashboard' ], 10, 3 );
    }

    public function register_admin_pages( $admin ): void {
        $pages = [
            [
                'id'              => 'analytics-dashboard',
                'page_title'      => __( 'Analytics Dashboard', 'subscriptionpro' ),
                'menu_title'      => __( 'Analytics', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->dashboard_page(), 'get_scheme' ],
                'parent_id'       => '',
                'priority'        => 230,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-chart-line',
            ],
            [
                'id'              => 'cohort-analysis',
                'page_title'      => __( 'Cohort Analysis', 'subscriptionpro' ),
                'menu_title'      => __( 'Cohorts', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->cohort_page(), 'get_scheme' ],
                'parent_id'       => 'analytics-dashboard',
                'priority'        => 231,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-table-cells',
            ],
            [
                'id'              => 'revenue-report',
                'page_title'      => __( 'Revenue Report', 'subscriptionpro' ),
                'menu_title'      => __( 'Revenue', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->revenue_report_page(), 'get_scheme' ],
                'parent_id'       => 'analytics-dashboard',
                'priority'        => 232,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-money-bill-trend-up',
            ],
            [
                'id'              => 'subscriber-report',
                'page_title'      => __( 'Subscriber Report', 'subscriptionpro' ),
                'menu_title'      => __( 'Subscribers', 'subscriptionpro' ),
                'capability'      => 'manage_options',
                'scheme_callback' => [ $this->subscriber_report_page(), 'get_scheme' ],
                'parent_id'       => 'analytics-dashboard',
                'priority'        => 233,
                'group'           => 'Commerce',
                'icon'            => 'fa-solid fa-users',
            ],
        ];

        foreach ( $pages as $page ) {
            $admin->register_page( $page );
        }
    }

    public function enqueue_admin_assets(): void {
        if ( ! is_admin() ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $ug   = isset( $_GET['ug_page'] ) ? sanitize_key( wp_unslash( (string) $_GET['ug_page'] ) ) : '';

        if ( 'subscriptionpro-dashboard' !== $page || ! in_array( $ug, [ 'analytics-dashboard', 'cohort-analysis', 'revenue-report', 'subscriber-report' ], true ) ) {
            return;
        }

        $module_url = plugin_dir_url( __FILE__ );

        wp_enqueue_style(
            'subscriptionpro-reports-analytics-admin',
            $module_url . 'assets/css/reports-analytics-admin.css',
            [ 'admin-base', 'admin-components' ],
            SUBSCRIPTIONPRO_VERSION
        );

        wp_enqueue_script(
            'subscriptionpro-reports-analytics-admin',
            $module_url . 'assets/js/reports-analytics-admin.js',
            [ 'jquery' ],
            SUBSCRIPTIONPRO_VERSION,
            true
        );
    }

    public function handle_admin_requests(): void {
        if ( ! is_admin() || ! current_user_can( $this->plugin->get_capability() ) ) {
            return;
        }

        if ( empty( $_GET['subscriptionpro_revenue_export'] ) ) {
            return;
        }

        if ( empty( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'subscriptionpro_revenue_export' ) ) {
            return;
        }

        $modules = $this->plugin->modules->get_all_modules( true );
        $meta    = $modules['reports_analytics'] ?? [];

        if ( ! empty( $meta['license_required'] ) && 'free' !== (string) $meta['license_required'] && empty( $meta['license_ok'] ) ) {
            wp_die(
                esc_html__( 'Revenue export is available in the premium edition only.', 'subscriptionpro' ),
                esc_html__( 'Premium Feature', 'subscriptionpro' ),
                [ 'response' => 403 ]
            );
        }

        $format = sanitize_key( wp_unslash( (string) $_GET['subscriptionpro_revenue_export'] ) );
        $start  = isset( $_GET['report_start'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['report_start'] ) ) : gmdate( 'Y-m-01' );
        $end    = isset( $_GET['report_end'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['report_end'] ) ) : gmdate( 'Y-m-t' );

        try {
            $start_dt = new \DateTime( $start . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
            $end_dt   = new \DateTime( $end . ' 23:59:59', new \DateTimeZone( 'UTC' ) );
        } catch ( \Exception $exception ) {
            return;
        }

        $rows = [];

        foreach ( $this->get_calculator()->get_revenue_by_plan( $start_dt, $end_dt ) as $plan ) {
            $rows[] = [
                'plan'    => (string) ( $plan['name'] ?? __( 'Unknown Plan', 'subscriptionpro' ) ),
                'gross'   => round( (float) ( $plan['gross'] ?? 0 ), 2 ),
                'refunds' => round( (float) ( $plan['refunds'] ?? 0 ), 2 ),
                'net'     => round( (float) ( $plan['net'] ?? 0 ), 2 ),
            ];
        }

        $filename = sprintf( 'subscriptionpro-revenue-%s-to-%s', $start, $end );

        if ( 'json' === $format ) {
            nocache_headers();
            header( 'Content-Type: application/json; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '.json"' );
            echo wp_json_encode(
                [
                    'start' => $start,
                    'end'   => $end,
                    'rows'  => $rows,
                ],
                JSON_PRETTY_PRINT
            );
            exit;
        }

        if ( 'csv' !== $format ) {
            return;
        }

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '.csv"' );

        $handle = fopen( 'php://output', 'w' );

        if ( false === $handle ) {
            exit;
        }

        fputcsv( $handle, [ 'Plan', 'Gross', 'Refunds', 'Net' ] );

        foreach ( $rows as $row ) {
            fputcsv( $handle, [ $row['plan'], $row['gross'], $row['refunds'], $row['net'] ] );
        }

        fclose( $handle );
        exit;
    }

    public function contribute_to_dashboard( array $module, DashboardRegistry $registry, $plugin ): void {
        unset( $module, $plugin );

        $now          = new \DateTime( 'now', new \DateTimeZone( 'UTC' ) );
        $period_start = ( clone $now )->modify( 'first day of this month' )->setTime( 0, 0, 0 );
        $period_end   = ( clone $now )->setTime( 23, 59, 59 );
        $mrr          = $this->get_calculator()->calculate_mrr( $now );
        $churn        = $this->get_calculator()->calculate_churn_rate( $period_start, $period_end );
        $trial_rate   = $this->get_calculator()->calculate_trial_conversion_rate( $period_start, $period_end );
        $forecast     = $this->get_forecaster()->forecast_mrr( 1 );
        $forecast_row = $forecast[0] ?? [];

        do_action(
            'subscriptionpro_dashboard_register_stat',
            [
                'id'       => 'analytics-mrr',
                'title'    => __( 'Current MRR', 'subscriptionpro' ),
                'value'    => number_format_i18n( $mrr, 2 ),
                'format'   => 'text',
                'icon'     => 'fa-solid fa-chart-line',
                'class'    => $mrr > 0 ? 'success' : 'info',
                'priority' => 30,
                'span'     => 3,
            ]
        );

        do_action(
            'subscriptionpro_dashboard_register_status',
            [
                'id'       => 'analytics-retention-health',
                'text'     => __( 'Retention Outlook', 'subscriptionpro' ),
                'detail'   => sprintf(
                    /* translators: 1: churn rate percentage, 2: trial conversion percentage */
                    __( 'Churn is %1$s%% and trial conversion is %2$s%% this month.', 'subscriptionpro' ),
                    number_format_i18n( $churn, 2 ),
                    number_format_i18n( $trial_rate, 2 )
                ),
                'icon'     => 'fa-solid fa-chart-pie',
                'badge'    => [
                    'text'       => $churn > 5 ? __( 'Monitor', 'subscriptionpro' ) : __( 'Stable', 'subscriptionpro' ),
                    'badge_type' => $churn > 5 ? 'warning' : 'success',
                ],
                'priority' => 18,
            ]
        );

        if ( ! empty( $forecast_row['predicted_mrr'] ) ) {
            do_action(
                'subscriptionpro_dashboard_register_coverage',
                [
                    'id'       => 'analytics-forecast-delta',
                    'title'    => __( 'Forecast vs Current MRR', 'subscriptionpro' ),
                    'value'    => max( 0, (float) $forecast_row['predicted_mrr'] ),
                    'max'      => max( 1, max( $mrr, (float) $forecast_row['predicted_mrr'] ) ),
                    'status'   => (float) $forecast_row['predicted_mrr'] >= $mrr ? 'success' : 'warning',
                    'label'    => sprintf(
                        /* translators: 1: forecast month, 2: predicted MRR */
                        __( 'Forecast for %1$s is %2$s.', 'subscriptionpro' ),
                        (string) ( $forecast_row['month'] ?? gmdate( 'Y-m' ) ),
                        number_format_i18n( (float) $forecast_row['predicted_mrr'], 2 )
                    ),
                    'priority' => 18,
                ]
            );
        }

        do_action(
            'subscriptionpro_dashboard_register_tile',
            [
                'title'    => __( 'Analytics Deck', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-chart-column',
                'content'  => __( 'Jump into revenue, cohort, and subscriber reports.', 'subscriptionpro' ),
                'footer'   => [
                    'label' => __( 'Open Analytics', 'subscriptionpro' ),
                    'url'   => admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=analytics-dashboard' ),
                ],
                'priority' => 28,
            ]
        );

        $registry->add_extra_card(
            [
                'span'      => 6,
                'priority'  => 30,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Growth Signals', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-magnifying-glass-chart',
                    'data'  => [
                        [
                            'type'    => 'list',
                            'items'   => [
                                [
                                    'title'       => __( 'Current MRR', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%s monthly recurring revenue is currently recognized.', 'subscriptionpro' ), number_format_i18n( $mrr, 2 ) ),
                                    'icon'        => 'fa-solid fa-sack-dollar',
                                ],
                                [
                                    'title'       => __( 'Churn Watch', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%s%% churn recorded across the current reporting window.', 'subscriptionpro' ), number_format_i18n( $churn, 2 ) ),
                                    'icon'        => 'fa-solid fa-arrow-trend-down',
                                ],
                                [
                                    'title'       => __( 'Trial Conversion', 'subscriptionpro' ),
                                    'description' => sprintf( __( '%s%% of tracked trials converted during this month.', 'subscriptionpro' ), number_format_i18n( $trial_rate, 2 ) ),
                                    'icon'        => 'fa-solid fa-flask',
                                ],
                            ],
                            'style'   => 'timeline',
                            'compact' => false,
                        ],
                    ],
                ],
            ],
            'row_3'
        );
    }

    public function get_calculator(): MetricsCalculator {
        if ( null === $this->calculator ) {
            $this->calculator = new MetricsCalculator( $this->plugin );
        }

        return $this->calculator;
    }

    public function get_snapshot_job(): MetricsSnapshotJob {
        if ( null === $this->snapshot_job ) {
            $this->snapshot_job = new MetricsSnapshotJob( $this->plugin, $this->get_calculator() );
        }

        return $this->snapshot_job;
    }

    public function get_forecaster(): RevenueForecaster {
        if ( null === $this->forecaster ) {
            $this->forecaster = new RevenueForecaster();
        }

        return $this->forecaster;
    }

    private function dashboard_page(): AnalyticsDashboardPage {
        if ( null === $this->dashboard_page ) {
            $this->dashboard_page = new AnalyticsDashboardPage( $this->plugin, $this->get_calculator(), $this->get_forecaster() );
        }

        return $this->dashboard_page;
    }

    private function cohort_page(): CohortAnalysisPage {
        if ( null === $this->cohort_page ) {
            $this->cohort_page = new CohortAnalysisPage( $this->plugin, $this->get_calculator() );
        }

        return $this->cohort_page;
    }

    private function revenue_report_page(): RevenueReportPage {
        if ( null === $this->revenue_report_page ) {
            $this->revenue_report_page = new RevenueReportPage( $this->plugin, $this->get_calculator() );
        }

        return $this->revenue_report_page;
    }

    private function subscriber_report_page(): SubscriberReportPage {
        if ( null === $this->subscriber_report_page ) {
            $this->subscriber_report_page = new SubscriberReportPage( $this->plugin, $this->get_calculator() );
        }

        return $this->subscriber_report_page;
    }
}
