<?php
/**
 * Contributor-driven framework dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\dashboard\pages;

use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\dashboard\DashboardRegistry;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DashboardPage extends BasePage {

    private DashboardRegistry $registry;

    public function __construct( $plugin ) {
        parent::__construct( $plugin );
        $this->registry = DashboardRegistry::get_instance();
    }

    public function get_scheme( $context ): array {
        $module_manager   = $this->plugin->modules->get_module_manager();
        $modules          = $module_manager ? $module_manager->get_all_modules() : [];
        $stat_cards       = $this->registry->get_stat_cards();
        $status_items     = $this->registry->get_status_items();
        $coverage_bars    = $this->registry->get_coverage_bars();
        $quick_tiles      = array_slice( $this->registry->get_quick_tiles(), 0, 6 );
        $recommendations  = $this->registry->get_recommendations();
        $active_modules   = count( array_filter( $modules, static fn( array $module ): bool => ! empty( $module['is_active'] ) ) );
        $inactive_modules = max( 0, count( $modules ) - $active_modules );
        $core_modules     = count( array_filter( $modules, static fn( array $module ): bool => ( $module['type'] ?? '' ) === 'core' ) );
        $gateway_modules  = $this->get_available_gateway_count();
        $feature_modules  = max( 0, count( $modules ) - $core_modules - $gateway_modules );
        $module_rows      = $this->build_module_rows( $modules );
        $status_rows      = $this->build_status_rows( $status_items );
        $operations_cards = array_merge(
            $this->registry->get_extra_cards( 'row_2' ),
            $this->registry->get_extra_cards( 'row_3' ),
            $this->registry->get_extra_cards( 'row_4' ),
            $this->registry->get_extra_cards( 'bottom' )
        );
        $sections         = [];

        if ( ! empty( $operations_cards ) ) {
            $sections[] = [
                'type'  => 'card',
                'id'    => 'subscriptionpro-dashboard-operations',
                'title' => __( 'Operations Boards', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-grid-2',
                'data'  => [
                    [
                        'type'    => 'grid',
                        'columns' => 12,
                        'gap'     => '20px',
                        'items'   => $this->build_operations_items( $operations_cards ),
                    ],
                ],
            ];
        }

        if ( ! empty( $stat_cards ) ) {
            $sections[] = [
                'type'    => 'grid',
                'id'      => 'subscriptionpro-dashboard-stats',
                'columns' => 12,
                'gap'     => '16px',
                'items'   => array_map(
                    static fn( array $card ): array => [
                        'span'      => (int) ( $card['span'] ?? 3 ),
                        'component' => array_diff_key( $card, array_flip( [ 'span', 'priority' ] ) ) + [ 'type' => 'stat-card' ],
                    ],
                    $stat_cards
                ),
            ];
        }

        if ( ! empty( $quick_tiles ) || ! empty( $modules ) ) {
            $sections[] = [
                'type'    => 'grid',
                'id'      => 'subscriptionpro-dashboard-snapshot-row',
                'columns' => 12,
                'gap'     => '20px',
                'items'   => [
                    [
                        'span'      => 8,
                        'component' => [
                            'type'  => 'card',
                            'id'    => 'subscriptionpro-dashboard-quick-access',
                            'title' => __( 'Quick Access', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-cells-large',
                            'data'  => [
                                [
                                    'type'    => 'grid',
                                    'columns' => 12,
                                    'gap'     => '16px',
                                    'items'   => $this->build_quick_access_items( $quick_tiles ),
                                ],
                            ],
                        ],
                    ],
                    [
                        'span'      => 4,
                        'component' => [
                            'type'  => 'card',
                            'id'    => 'subscriptionpro-dashboard-platform-snapshot',
                            'title' => __( 'Platform Snapshot', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-chart-pie',
                            'data'  => [
                                [
                                    'type'       => 'chart',
                                    'chart_type' => 'doughnut',
                                    'height'     => '260px',
                                    'labels'     => [
                                        __( 'Active', 'subscriptionpro' ),
                                        __( 'Inactive', 'subscriptionpro' ),
                                        __( 'Core', 'subscriptionpro' ),
                                        __( 'Gateways', 'subscriptionpro' ),
                                        __( 'Features', 'subscriptionpro' ),
                                    ],
                                    'datasets'   => [
                                        [
                                            'label'           => __( 'Module Mix', 'subscriptionpro' ),
                                            'data'            => [
                                                $active_modules,
                                                $inactive_modules,
                                                $core_modules,
                                                $gateway_modules,
                                                $feature_modules,
                                            ],
                                            'backgroundColor' => [
                                                '#20a464',
                                                '#c8d3e3',
                                                '#1f7ae0',
                                                '#f59e0b',
                                                '#8b5cf6',
                                            ],
                                            'borderWidth'     => 0,
                                        ],
                                    ],
                                ],
                                [
                                    'type'  => 'list',
                                    'items' => [
                                        [
                                            'icon' => 'fa-solid fa-bolt',
                                            'text' => sprintf( __( '%d active modules running.', 'subscriptionpro' ), $active_modules ),
                                        ],
                                        [
                                            'icon' => 'fa-solid fa-plug-circle-bolt',
                                            'text' => sprintf( __( '%d gateway modules available.', 'subscriptionpro' ), $gateway_modules ),
                                        ],
                                        [
                                            'icon' => 'fa-solid fa-layer-group',
                                            'text' => sprintf( __( '%d feature modules installed.', 'subscriptionpro' ), $feature_modules ),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        $row3_items = [];

        if ( ! empty( $status_rows ) ) {
            $row3_items[] = [
                'span'      => 4,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Module Status', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-signal',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-dashboard-status-table',
                            'columns'    => [
                                'module' => [ 'title' => __( 'Module', 'subscriptionpro' ) ],
                                'status' => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                'detail' => [ 'title' => __( 'Detail', 'subscriptionpro' ) ],
                            ],
                            'data'       => $status_rows,
                            'pagination' => [ 'enabled' => count( $status_rows ) > 8, 'page_size' => 8 ],
                            'searchable' => false,
                        ],
                    ],
                ],
            ];
        }

        if ( ! empty( $coverage_bars ) ) {
            $row3_items[] = [
                'span'      => 4,
                'component' => [
                    'type'  => 'card',
                    'id'    => 'subscriptionpro-dashboard-coverage-card',
                    'title' => __( 'Coverage', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-column',
                    'data'  => array_map(
                        static fn( array $bar ): array => array_merge(
                            [ 'type' => 'progress' ],
                            array_diff_key( $bar, array_flip( [ 'priority' ] ) )
                        ),
                        $coverage_bars
                    ),
                ],
            ];
        }

        $recommendation_components = [];

        foreach ( $recommendations as $recommendation ) {
            $priority = (string) ( $recommendation['priority'] ?? 'low' );

            switch ( $priority ) {
                case 'critical':
                case 'high':
                    $alert_type = 'warning';
                    break;
                case 'medium':
                    $alert_type = 'info';
                    break;
                default:
                    $alert_type = 'success';
                    break;
            }

            $component = [
                'type'       => 'alert-box',
                'alert_type' => $alert_type,
                'title'      => (string) ( $recommendation['title'] ?? __( 'Recommendation', 'subscriptionpro' ) ),
                'message'    => (string) ( $recommendation['description'] ?? '' ),
            ];

            if ( ! empty( $recommendation['action'] ) ) {
                $component['actions'] = [
                    $this->create_url_button(
                        (string) ( $recommendation['action_label'] ?? __( 'Open', 'subscriptionpro' ) ),
                        (string) $recommendation['action'],
                        'secondary',
                        'fa-solid fa-arrow-right'
                    ),
                ];
            }

            $recommendation_components[] = $component;
        }

        if ( ! empty( $recommendation_components ) ) {
            $row3_items[] = [
                'span'      => 4,
                'component' => [
                    'type'  => 'card',
                    'title' => __( 'Recommendations', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-lightbulb',
                    'data'  => array_slice( $recommendation_components, 0, 4 ),
                ],
            ];
        }

        if ( ! empty( $row3_items ) ) {
            $sections[] = [
                'type'    => 'grid',
                'id'      => 'subscriptionpro-dashboard-row-3',
                'columns' => 12,
                'gap'     => '20px',
                'items'   => $row3_items,
            ];
        }

        $sections[] = [
            'type'  => 'card',
            'id'    => 'subscriptionpro-dashboard-modules',
            'title' => __( 'Module Overview', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-list-check',
            'data'  => [
                [
                    'type'       => 'data-table',
                    'id'         => 'subscriptionpro-dashboard-module-table',
                    'columns'    => [
                        'name'        => [ 'title' => __( 'Module', 'subscriptionpro' ) ],
                        'type'        => [ 'title' => __( 'Type', 'subscriptionpro' ) ],
                        'status'      => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                        'description' => [ 'title' => __( 'Description', 'subscriptionpro' ) ],
                    ],
                    'data'       => $module_rows,
                    'searchable' => true,
                    'pagination' => [ 'enabled' => count( $module_rows ) > 10, 'page_size' => 10 ],
                    'empty_state'=> [ 'title' => __( 'No modules registered yet.', 'subscriptionpro' ) ],
                ],
            ],
        ];

        $scheme = [
            'type'      => 'page',
            'id'        => 'subscriptionpro-dashboard',
            'page_slug' => 'dashboard',
            'class'     => 'subscriptionpro-dashboard-page subscriptionpro-page-no-sidebar subscriptionpro-dashboard-page',
            'header'    => [
                'title'    => __( 'SubscriptionPro Dashboard', 'subscriptionpro' ),
                'subtitle' => __( 'A contributor-driven operations dashboard where modules can publish their own stats, quick actions, and recommendations.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-gauge-high',
                'badge'    => [
                    'text'       => sprintf(
                        /* translators: 1: active module count, 2: total module count */
                        __( '%1$d / %2$d Active', 'subscriptionpro' ),
                        $active_modules,
                        count( $modules )
                    ),
                    'badge_type' => 'info',
                ],
                'actions'  => [
                    $this->create_url_button(
                        __( 'Manage Modules', 'subscriptionpro' ),
                        admin_url( 'admin.php?page=subscriptionpro-dashboard&ug_page=modules-manager' ),
                        'secondary',
                        'fa-solid fa-puzzle-piece'
                    ),
                ],
            ],
            'data'      => $sections,
            'form'      => [ 'enable' => false ],
        ];

        return apply_filters( 'subscriptionpro_dashboard_scheme', $scheme, $context, $this->registry );
    }

    private function build_quick_access_items( array $quick_tiles ): array {
        $items = [];

        foreach ( $quick_tiles as $tile ) {
            $card = [
                'type'  => 'card',
                'title' => (string) ( $tile['title'] ?? __( 'Quick Link', 'subscriptionpro' ) ),
                'icon'  => (string) ( $tile['icon'] ?? 'fa-solid fa-arrow-up-right-from-square' ),
                'data'  => [
                    [
                        'type'    => 'html',
                        'content' => '<p>' . esc_html( (string) ( $tile['content'] ?? '' ) ) . '</p>',
                    ],
                ],
            ];

            if ( ! empty( $tile['footer']['url'] ) ) {
                $card['actions'] = [
                    $this->create_url_button(
                        (string) ( $tile['footer']['label'] ?? __( 'Open', 'subscriptionpro' ) ),
                        (string) $tile['footer']['url'],
                        'secondary',
                        'fa-solid fa-arrow-up-right-from-square'
                    ),
                ];
            }

            $items[] = [
                'span'      => 4,
                'component' => $card,
            ];
        }

        return $items;
    }

    private function build_status_rows( array $status_items ): array {
        return array_map(
            fn( array $item ): array => [
                'module' => esc_html( (string) ( $item['text'] ?? $item['label'] ?? __( 'Module', 'subscriptionpro' ) ) ),
                'status' => [
                    'content' => esc_html( (string) ( $item['badge']['text'] ?? $item['detail'] ?? __( 'Unknown', 'subscriptionpro' ) ) ),
                    'class'   => esc_html( (string) ( $item['badge']['badge_type'] ?? 'secondary' ) ),
                ],
                'detail' => esc_html( (string) ( $item['detail'] ?? '' ) ),
            ],
            $status_items
        );
    }

    private function build_operations_items( array $cards ): array {
        $count = count( $cards );
        $items = [];

        foreach ( $cards as $card ) {
            $span = (int) ( $card['span'] ?? ( $count >= 3 ? 4 : 6 ) );

            if ( $count >= 3 && $span >= 6 ) {
                $span = 4;
            } elseif ( $span > 6 ) {
                $span = 6;
            } elseif ( $span <= 0 ) {
                $span = 4;
            }

            $items[] = [
                'span'      => $span,
                'component' => $this->normalize_operations_component( $card['component'] ),
            ];
        }

        return $items;
    }

    private function normalize_operations_component( array $component ): array {
        if ( empty( $component['data'] ) || ! is_array( $component['data'] ) ) {
            return $component;
        }

        foreach ( $component['data'] as $index => $item ) {
            if ( ! is_array( $item ) || ( $item['type'] ?? '' ) !== 'list' || empty( $item['items'] ) || ! is_array( $item['items'] ) ) {
                continue;
            }

            $component['data'][ $index ]['items'] = array_map(
                static function ( $list_item ): array {
                    if ( ! is_array( $list_item ) ) {
                        return [
                            'text' => (string) $list_item,
                        ];
                    }

                    if ( ! empty( $list_item['text'] ) ) {
                        return $list_item;
                    }

                    $title       = isset( $list_item['title'] ) ? trim( (string) $list_item['title'] ) : '';
                    $description = isset( $list_item['description'] ) ? trim( (string) $list_item['description'] ) : '';
                    $text        = $title;

                    if ( '' !== $description ) {
                        $text = '' !== $text ? $text . ': ' . $description : $description;
                    }

                    $normalized = $list_item;
                    $normalized['text'] = $text;

                    return $normalized;
                },
                $item['items']
            );
        }

        return $component;
    }

    private function build_module_rows( array $modules ): array {
        $rows = [];

        foreach ( $modules as $module ) {
            $is_active = ! empty( $module['is_active'] );
            $rows[]    = [
                'name'        => esc_html( (string) ( $module['name'] ?? $module['id'] ?? '' ) ),
                'type'        => esc_html( ucfirst( (string) ( $module['type'] ?? 'feature' ) ) ),
                'status'      => [
                    'content' => esc_html( $is_active ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ) ),
                    'class'   => $is_active ? 'success' : 'secondary',
                ],
                'description' => esc_html( (string) ( $module['description'] ?? '' ) ),
            ];
        }

        return $rows;
    }

    private function get_available_gateway_count(): int {
        $module = $this->plugin->modules->get( 'payment_gateways' );

        if ( ! $module || ! method_exists( $module, 'get_provider_definitions' ) || ! method_exists( $module, 'is_provider_allowed' ) ) {
            return 0;
        }

        $count = 0;

        foreach ( (array) $module->get_provider_definitions() as $provider_id => $definition ) {
            if ( ! is_array( $definition ) ) {
                continue;
            }

            if ( $module->is_provider_allowed( (string) $provider_id ) ) {
                ++$count;
            }
        }

        return $count;
    }
}
