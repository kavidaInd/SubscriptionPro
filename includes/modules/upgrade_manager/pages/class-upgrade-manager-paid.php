<?php

namespace SubscriptionPro\modules\upgrade_manager\pages;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class UpgradeManagerPaid extends UpgradeManagerPage {

    public function get_scheme( $context ): array {
        $status = $this->license_status();

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-upgrade-manager-paid',
            'page_slug' => 'upgrade-manager-paid',
            'header'    => [
                'title'    => __( 'Subscription & Entitlements', 'subscriptionpro' ),
                'subtitle' => __( 'Review the current subscription, refresh the license status, and move to a higher plan when your needs expand.', 'subscriptionpro' ),
                'badge'    => $this->status_badge( $status ),
                'actions'  => array_values( array_filter( [
                    $this->create_url_button( __( 'License Dashboard', 'subscriptionpro' ), $this->get_page_url( 'upgrade-manager' ), 'secondary', 'dashicons-arrow-left-alt' ),
                    $this->create_ajax_button( __( 'Refresh Status', 'subscriptionpro' ), 'subscriptionpro_upgrade_manager_refresh_status', [], 'primary', 'dashicons-update' ),
                    $status['manage_url'] ? $this->create_url_button( __( 'Manage Billing', 'subscriptionpro' ), $status['manage_url'], 'secondary', 'dashicons-admin-links' ) : null,
                    $this->create_url_button( __( 'See Higher Plans', 'subscriptionpro' ), $status['upgrade_url'], 'secondary', 'dashicons-external' ),
                ] ) ),
            ],
            'data'      => [
                ! $status['is_pro'] ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'No active paid subscription detected', 'subscriptionpro' ),
                    'message'    => __( 'This page becomes your subscription dashboard once a license is activated. For now, use the Free Mode page to activate an existing key or compare plans.', 'subscriptionpro' ),
                    'actions'    => [
                        [
                            'type'         => 'button',
                            'text'         => __( 'Open Free Mode Page', 'subscriptionpro' ),
                            'button_style' => 'primary',
                            'url'          => $this->get_page_url( 'upgrade-manager-free' ),
                        ],
                    ],
                ] : [
                    'type'       => 'alert-box',
                    'alert_type' => 'success',
                    'title'      => __( 'Your subscription is active', 'subscriptionpro' ),
                    'message'    => __( 'This framework is currently operating with paid entitlements. The details below reflect the last confirmed local license state.', 'subscriptionpro' ),
                ],
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '16px',
                    'items'   => [
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Plan', 'subscriptionpro' ), 'value' => $status['plan_label'], 'format' => 'string', 'icon' => 'dashicons-awards', 'class' => $status['is_pro'] ? 'success' : 'warning' ] ],
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Status', 'subscriptionpro' ), 'value' => ucfirst( $status['status'] ?: 'free' ), 'format' => 'string', 'icon' => 'dashicons-yes-alt', 'class' => $status['is_valid'] ? 'success' : 'warning' ] ],
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Expiry', 'subscriptionpro' ), 'value' => $status['expires_label'] ?: __( 'Not reported', 'subscriptionpro' ), 'format' => 'string', 'icon' => 'dashicons-calendar-alt', 'class' => $status['expires_label'] ? 'info' : 'warning' ] ],
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Included Modules', 'subscriptionpro' ), 'value' => count( $this->current_plan_modules() ), 'format' => 'number', 'icon' => 'dashicons-admin-plugins', 'class' => 'success' ] ],
                    ],
                ],
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '20px',
                    'items'   => [
                        [
                            'span'       => 5,
                            'responsive' => [ 'lg' => 12 ],
                            'component'  => [
                                'type'           => 'card',
                                'title'          => __( 'Current Subscription', 'subscriptionpro' ),
                                'icon'           => 'dashicons-admin-network',
                                'data'           => [
                                    [
                                        'type'       => 'data-table',
                                        'id'         => 'subscriptionpro-paid-plan-overview',
                                        'columns'    => [
                                            'item'  => [ 'title' => __( 'Item', 'subscriptionpro' ) ],
                                            'value' => [ 'title' => __( 'Value', 'subscriptionpro' ) ],
                                        ],
                                        'data'       => $this->plan_overview_rows( $status ),
                                        'searchable' => false,
                                        'pagination' => [ 'enabled' => false ],
                                    ],
                                ],
                                'footer_actions' => [
                                    $this->create_ajax_button( __( 'Deactivate License', 'subscriptionpro' ), 'subscriptionpro_upgrade_manager_deactivate', [], 'danger', 'dashicons-dismiss', __( 'Deactivate this license on the current site and return to free mode?', 'subscriptionpro' ) ),
                                ],
                            ],
                        ],
                        [
                            'span'       => 7,
                            'responsive' => [ 'lg' => 12 ],
                            'component'  => [
                                'type'  => 'card',
                                'title' => __( 'What Your Current Plan Unlocks', 'subscriptionpro' ),
                                'icon'  => 'dashicons-shield-alt',
                                'data'  => [
                                    [
                                        'type'       => 'data-table',
                                        'id'         => 'subscriptionpro-paid-plan-modules',
                                        'columns'    => [
                                            'module'      => [ 'title' => __( 'Module', 'subscriptionpro' ) ],
                                            'group'       => [ 'title' => __( 'Group', 'subscriptionpro' ), 'width' => '130px' ],
                                            'description' => [ 'title' => __( 'Capability Added', 'subscriptionpro' ) ],
                                        ],
                                        'data'       => array_map( static function ( array $row ): array {
                                            unset( $row['license'], $row['status'] );
                                            return $row;
                                        }, $this->build_module_rows( true ) ),
                                        'searchable' => true,
                                        'pagination' => [ 'enabled' => false ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Upgrade Path', 'subscriptionpro' ),
                    'icon'  => 'dashicons-chart-line',
                    'data'  => [
                        [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Need more sites, more seats, or a higher plan tier?', 'subscriptionpro' ),
                            'message'    => __( 'Use the upgrade path below to move from your current subscription to a larger plan. The framework keeps your current settings and license state while you move to a higher tier.', 'subscriptionpro' ),
                            'actions'    => array_values( array_filter( [
                                [
                                    'type'         => 'button',
                                    'text'         => __( 'View Higher Plans', 'subscriptionpro' ),
                                    'button_style' => 'primary',
                                    'url'          => $status['upgrade_url'],
                                    'target'       => '_blank',
                                ],
                                $status['manage_url'] ? [
                                    'type'         => 'button',
                                    'text'         => __( 'Open Billing Portal', 'subscriptionpro' ),
                                    'button_style' => 'secondary',
                                    'url'          => $status['manage_url'],
                                    'target'       => '_blank',
                                ] : null,
                            ] ) ),
                        ],
                    ],
                ],
            ],
            'form'      => [ 'enable' => false ],
        ];
    }
}
