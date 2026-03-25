<?php
/**
 * Usage dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\usage_metering\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\SubscriptionsTable;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\usage_metering\db\UsageRecordsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UsageDashboardPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode    = $this->is_soft_gated_module_preview( 'usage_metering' );
        $records         = $preview_mode ? [] : ( new UsageRecordsTable() )->find_where( [], 5000, 0 );
        $subscriptions   = $preview_mode ? [] : ( new SubscriptionsTable() )->find_where( [], 500, 0 );
        $metric_totals   = [];
        $subscription_map = [];

        foreach ( $subscriptions as $subscription ) {
            $subscription_map[ (int) $subscription['id'] ] = $subscription;
        }

        foreach ( $records as $record ) {
            $metric = (string) ( $record['metric_key'] ?? '' );

            if ( '' === $metric ) {
                continue;
            }

            if ( ! isset( $metric_totals[ $metric ] ) ) {
                $metric_totals[ $metric ] = [
                    'total'       => 0,
                    'subscribers' => [],
                ];
            }

            $metric_totals[ $metric ]['total'] += (int) ( $record['quantity'] ?? 0 );
            $metric_totals[ $metric ]['subscribers'][ (int) ( $record['subscription_id'] ?? 0 ) ] = true;
        }

        $rows = [];
        $chart_labels = [];
        $chart_values = [];
        $dashboard_notices = [];

        foreach ( $metric_totals as $metric => $stats ) {
            $rows[] = [
                'metric'       => esc_html( ucwords( str_replace( '_', ' ', $metric ) ) ),
                'total_usage'  => esc_html( (string) (int) $stats['total'] ),
                'subscribers'  => esc_html( (string) count( $stats['subscribers'] ) ),
            ];
        }

        usort(
            $rows,
            static fn( array $left, array $right ): int => (int) str_replace( ',', '', (string) $right['total_usage'] ) <=> (int) str_replace( ',', '', (string) $left['total_usage'] )
        );

        foreach ( array_slice( $rows, 0, 8 ) as $row ) {
            $chart_labels[] = wp_strip_all_tags( (string) $row['metric'] );
            $chart_values[] = (int) str_replace( ',', '', (string) $row['total_usage'] );
        }

        if ( $preview_mode ) {
            $rows = [
                [ 'metric' => __( 'API Calls', 'subscriptionpro' ), 'total_usage' => '124500', 'subscribers' => '42' ],
                [ 'metric' => __( 'Storage GB', 'subscriptionpro' ), 'total_usage' => '3820', 'subscribers' => '27' ],
                [ 'metric' => __( 'Seats', 'subscriptionpro' ), 'total_usage' => '490', 'subscribers' => '19' ],
            ];
            $chart_labels = array_column( $rows, 'metric' );
            $chart_values = [ 124500, 3820, 490 ];
            $dashboard_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'info',
                'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                'message'    => __( 'This dashboard is showing sample metering data only. Activate Pro to inspect real usage events, unbilled records, and per-metric volume.', 'subscriptionpro' ),
            ];
        } elseif ( empty( $records ) ) {
            $dashboard_notices[] = [
                'type'       => 'alert-box',
                'alert_type' => 'warning',
                'title'      => __( 'No Usage Has Been Recorded Yet', 'subscriptionpro' ),
                'message'    => __( 'The metering engine is loaded, but there are no usage events in the table yet. Confirm your product is posting events to the REST recorder and that license authentication is working.', 'subscriptionpro' ),
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-usage-dashboard',
            'page_slug' => 'usage-dashboard',
            'class'     => 'subscriptionpro-usage-metering-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Usage Metering', 'subscriptionpro' ),
                'subtitle' => __( 'Inspect tracked metrics, spot high-consumption subscriptions, and manage how overage billing will be generated on renewal.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-gauge-high',
                'actions'  => [
                    $this->create_url_button( __( 'Configure Limits', 'subscriptionpro' ), $this->get_page_url( 'usage-limits' ), 'primary', 'fa-solid fa-ruler-combined' ),
                ],
            ],
            'data'      => $this->prepend_soft_gated_module_notice(
                'usage_metering',
                __( 'Usage Metering', 'subscriptionpro' ),
                [
                    ...$dashboard_notices,
                    [
                    'type'  => 'section',
                    'title' => __( 'Usage Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Tracked Records', 'subscriptionpro' ), 'value' => count( $records ), 'icon' => 'fa-solid fa-database', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Unique Metrics', 'subscriptionpro' ), 'value' => count( $metric_totals ), 'icon' => 'fa-solid fa-wave-square', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Metered Subscriptions', 'subscriptionpro' ), 'value' => count( array_unique( array_map( static fn( array $row ): int => (int) $row['subscription_id'], $records ) ) ), 'icon' => 'fa-solid fa-users', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Unbilled Usage Rows', 'subscriptionpro' ), 'value' => count( array_filter( $records, static fn( array $row ): bool => empty( $row['billed'] ) ) ), 'icon' => 'fa-solid fa-file-invoice-dollar', 'class' => 'warning' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'Metric Overview', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-table-list',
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
                                        'title' => __( 'Top Metrics', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-bar',
                                        'data'  => [
                                            [
                                                'type'        => 'data-table',
                                                'id'          => 'subscriptionpro-usage-dashboard-table',
                                                'columns'     => [
                                                    'metric'      => [ 'title' => __( 'Metric', 'subscriptionpro' ) ],
                                                    'total_usage' => [ 'title' => __( 'Total Usage', 'subscriptionpro' ) ],
                                                    'subscribers' => [ 'title' => __( 'Subscribers', 'subscriptionpro' ) ],
                                                ],
                                                'data'        => array_slice( $rows, 0, 20 ),
                                                'searchable'  => false,
                                                'pagination'  => [ 'enabled' => false ],
                                                'empty_state' => [ 'title' => __( 'No usage has been recorded yet.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Top Metric Distribution', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-column',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'bar',
                                                'height'     => '260px',
                                                'labels'     => $chart_labels,
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Usage', 'subscriptionpro' ),
                                                        'data'            => $chart_values,
                                                        'backgroundColor' => '#1f7ae0',
                                                    ],
                                                ],
                                            ],
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Usage is recorded against the current subscription billing period at the moment the event is received.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Overage items are appended to the next renewal invoice using the completed period totals.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'The REST endpoint can be protected by a license key so external products can safely push consumption data.', 'subscriptionpro' ) ],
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
}
