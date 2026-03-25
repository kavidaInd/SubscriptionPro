<?php
/**
 * License dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\license_manager\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\license_manager\db\LicenseActivationsTable;
use SubscriptionPro\modules\license_manager\db\LicenseKeysTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LicenseDashboard extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $keys        = new LicenseKeysTable();
        $activations = new LicenseActivationsTable();
        $all_keys    = $keys->find_where( [], 500, 0 );
        $active      = 0;
        $suspended   = 0;
        $expiring    = 0;
        $recent_rows = [];
        $usage_rows  = [];

        foreach ( $all_keys as $key ) {
            if ( 'active' === (string) $key['status'] ) {
                $active++;
            } else {
                $suspended++;
            }

            if ( ! empty( $key['expires_at'] ) && strtotime( (string) $key['expires_at'] ) <= strtotime( '+30 days' ) ) {
                $expiring++;
            }

            $recent_rows[] = [
                'key'         => esc_html( (string) $key['license_key'] ),
                'status'      => [
                    'content' => esc_html( ucfirst( (string) $key['status'] ) ),
                    'class'   => 'active' === (string) $key['status'] ? 'success' : 'warning',
                ],
                'activations' => esc_html( (int) $key['activations_used'] . ' / ' . (int) $key['activations_limit'] ),
                'expires'     => esc_html( ! empty( $key['expires_at'] ) ? $this->format_date_time( (string) $key['expires_at'] ) : __( 'Never', 'subscriptionpro' ) ),
            ];

            $usage_rows[] = [
                'key'   => (string) $key['license_key'],
                'used'  => (int) $key['activations_used'],
                'limit' => max( 1, (int) $key['activations_limit'] ),
            ];
        }

        usort(
            $usage_rows,
            static fn( array $left, array $right ): int => ( $right['used'] <=> $left['used'] )
        );

        $usage_rows = array_slice( $usage_rows, 0, 6 );
        $usage_labels = array_map(
            static fn( array $row ): string => substr( $row['key'], 0, 12 ) . ( strlen( $row['key'] ) > 12 ? '…' : '' ),
            $usage_rows
        );
        $usage_values = array_map( static fn( array $row ): int => (int) $row['used'], $usage_rows );
        $usage_limits = array_map( static fn( array $row ): int => (int) $row['limit'], $usage_rows );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-license-dashboard',
            'page_slug' => 'license-dashboard',
            'class'     => 'subscriptionpro-license-dashboard subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'License Dashboard', 'subscriptionpro' ),
                'subtitle' => __( 'Track license issuance, activation volume, and active key health across all products.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-key',
            ],
            'data'      => [
                [
                    'type'  => 'section',
                    'title' => __( 'License Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Keys', 'subscriptionpro' ), 'value' => count( $all_keys ), 'icon' => 'fa-solid fa-key', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Keys', 'subscriptionpro' ), 'value' => $active, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Suspended Keys', 'subscriptionpro' ), 'value' => $suspended, 'icon' => 'fa-solid fa-circle-pause', 'class' => 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Active Activations', 'subscriptionpro' ), 'value' => $activations->count( [ 'is_active' => 1 ] ), 'icon' => 'fa-solid fa-plug-circle-check', 'class' => 'secondary' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Keys Expiring Within 30 Days', 'subscriptionpro' ), 'value' => $expiring, 'icon' => 'fa-regular fa-clock', 'class' => $expiring > 0 ? 'warning' : 'success' ] ],
                                [ 'span' => 6, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Available REST Endpoints', 'subscriptionpro' ), 'value' => 5, 'icon' => 'fa-solid fa-code-branch', 'class' => 'info' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'section',
                    'title' => __( 'License Visuals', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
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
                                        'title' => __( 'Key Status Mix', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-pie',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'doughnut',
                                                'height'     => '260px',
                                                'labels'     => [
                                                    __( 'Active', 'subscriptionpro' ),
                                                    __( 'Suspended', 'subscriptionpro' ),
                                                    __( 'Expiring Soon', 'subscriptionpro' ),
                                                ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Keys', 'subscriptionpro' ),
                                                        'data'            => [ $active, $suspended, $expiring ],
                                                        'backgroundColor' => [ '#20a464', '#f59e0b', '#1f7ae0' ],
                                                        'borderWidth'     => 0,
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
                                        'title' => __( 'Top Activation Usage', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-column',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'bar',
                                                'height'     => '260px',
                                                'labels'     => $usage_labels,
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Used', 'subscriptionpro' ),
                                                        'data'            => $usage_values,
                                                        'backgroundColor' => '#1f7ae0',
                                                    ],
                                                    [
                                                        'label'           => __( 'Limit', 'subscriptionpro' ),
                                                        'data'            => $usage_limits,
                                                        'backgroundColor' => '#c8d3e3',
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
                    'title' => __( 'Operations', 'subscriptionpro' ),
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
                                        'title' => __( 'Recent License Activity', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-key',
                                        'data'  => [
                                            [
                                                'type'       => 'data-table',
                                                'id'         => 'subscriptionpro-license-dashboard-table',
                                                'columns'    => [
                                                    'key'         => [ 'title' => __( 'Key', 'subscriptionpro' ) ],
                                                    'status'      => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                    'activations' => [ 'title' => __( 'Activations', 'subscriptionpro' ) ],
                                                    'expires'     => [ 'title' => __( 'Expiry', 'subscriptionpro' ) ],
                                                ],
                                                'data'       => array_slice( $recent_rows, 0, 8 ),
                                                'searchable' => false,
                                                'pagination' => [ 'enabled' => false ],
                                                'empty_state'=> [ 'title' => __( 'No license keys exist yet.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 4,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Workspace Guide', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-compass',
                                        'data'  => [
                                            [
                                                'type'  => 'list',
                                                'items' => [
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Keys are issued automatically from subscription events when auto-generation is enabled.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Activations are tracked per domain and counted against each key limit.', 'subscriptionpro' ) ],
                                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Product downloads and update payloads are served from the dedicated update routes.', 'subscriptionpro' ) ],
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
        ];
    }
}
