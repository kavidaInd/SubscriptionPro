<?php

namespace SubscriptionPro\modules\upgrade_manager\pages;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class UpgradeManagerDashboard extends UpgradeManagerPage {

    public function get_scheme( $context ): array {
        $status         = $this->license_status();
        $locked_modules = $this->free_locked_modules();

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-upgrade-manager-dashboard',
            'page_slug' => 'upgrade-manager',
            'header'    => [
                'title'    => __( 'License & Subscription Center', 'subscriptionpro' ),
                'subtitle' => $status['is_pro']
                    ? __( 'Manage the current subscription, review licensed modules, and move to a higher plan when you need more capacity.', 'subscriptionpro' )
                    : __( 'See what the current plan includes, what requires a license, and activate a license whenever you are ready.', 'subscriptionpro' ),
                'badge'    => $this->status_badge( $status ),
                'actions'  => [
                    $this->create_url_button( __( 'Free Mode Page', 'subscriptionpro' ), $this->get_page_url( 'upgrade-manager-free' ), 'secondary', 'dashicons-unlock' ),
                    $this->create_url_button( __( 'Subscription Page', 'subscriptionpro' ), $this->get_page_url( 'upgrade-manager-paid' ), 'secondary', 'dashicons-admin-network' ),
                    $this->create_ajax_button( __( 'Refresh License Status', 'subscriptionpro' ), 'subscriptionpro_upgrade_manager_refresh_status', [], 'primary', 'dashicons-update' ),
                ],
            ],
            'data'      => [
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '16px',
                    'items'   => [
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Current Plan', 'subscriptionpro' ), 'value' => $status['plan_label'], 'format' => 'string', 'icon' => 'dashicons-awards', 'class' => $status['is_pro'] ? 'success' : 'warning' ] ],
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Included Modules', 'subscriptionpro' ), 'value' => count( $this->current_plan_modules() ), 'format' => 'number', 'icon' => 'dashicons-admin-plugins', 'class' => 'info' ] ],
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'Licensed Modules', 'subscriptionpro' ), 'value' => $status['is_pro'] ? count( $this->current_plan_modules() ) : count( $locked_modules ), 'format' => 'number', 'icon' => 'dashicons-lock', 'class' => $status['is_pro'] ? 'success' : 'warning' ] ],
                        [ 'span' => 3, 'responsive' => [ 'md' => 6, 'sm' => 12 ], 'component' => [ 'type' => 'stat-card', 'title' => __( 'License State', 'subscriptionpro' ), 'value' => $status['is_pro'] ? __( 'Active', 'subscriptionpro' ) : __( 'Free', 'subscriptionpro' ), 'format' => 'string', 'icon' => 'dashicons-clock', 'class' => $status['is_pro'] ? 'success' : 'warning' ] ],
                    ],
                ],
                [
                    'type'       => 'alert-box',
                    'alert_type' => $status['is_pro'] ? 'success' : 'warning',
                    'title'      => $status['is_pro']
                        ? __( 'Your licensed entitlements are active', 'subscriptionpro' )
                        : __( 'Free framework mode is active, but licensed modules remain locked', 'subscriptionpro' ),
                    'message'    => $status['is_pro']
                        ? __( 'Your subscription unlocks the advanced framework modules on this site. Use the Subscription page to review the current plan, expiry date, and available upgrade paths.', 'subscriptionpro' )
                        : sprintf(
                            __( 'You currently have access to %1$d modules, while %2$d advanced modules still require a license.', 'subscriptionpro' ),
                            count( $this->current_plan_modules() ),
                            count( $locked_modules )
                        ),
                    'actions'    => [
                        [
                            'type'         => 'button',
                            'text'         => $status['is_pro'] ? __( 'Open Subscription Details', 'subscriptionpro' ) : __( 'See Plans', 'subscriptionpro' ),
                            'button_style' => 'primary',
                            'url'          => $status['is_pro'] ? $this->get_page_url( 'upgrade-manager-paid' ) : $status['upgrade_url'],
                            'target'       => $status['is_pro'] ? '' : '_blank',
                        ],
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
                                'type'  => 'card',
                                'title' => __( 'Current License Snapshot', 'subscriptionpro' ),
                                'icon'  => 'dashicons-admin-network',
                                'data'  => [
                                    [
                                        'type'       => 'data-table',
                                        'id'         => 'subscriptionpro-license-overview',
                                        'columns'    => [
                                            'item'  => [ 'title' => __( 'Item', 'subscriptionpro' ) ],
                                            'value' => [ 'title' => __( 'Value', 'subscriptionpro' ) ],
                                        ],
                                        'data'       => $this->plan_overview_rows( $status ),
                                        'searchable' => false,
                                        'pagination' => [ 'enabled' => false ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'span'       => 7,
                            'responsive' => [ 'lg' => 12 ],
                            'component'  => [
                                'type'  => 'card',
                                'title' => __( 'Plan Coverage by Module', 'subscriptionpro' ),
                                'icon'  => 'dashicons-list-view',
                                'data'  => [
                                    [
                                        'type'       => 'data-table',
                                        'id'         => 'subscriptionpro-license-feature-matrix',
                                        'columns'    => [
                                            'module'      => [ 'title' => __( 'Module', 'subscriptionpro' ) ],
                                            'group'       => [ 'title' => __( 'Group', 'subscriptionpro' ), 'width' => '130px' ],
                                            'license'     => [ 'title' => __( 'Plan', 'subscriptionpro' ), 'width' => '90px' ],
                                            'status'      => [ 'title' => __( 'Current Access', 'subscriptionpro' ), 'width' => '140px' ],
                                            'description' => [ 'title' => __( 'Why It Matters', 'subscriptionpro' ) ],
                                        ],
                                        'data'       => $this->build_module_rows(),
                                        'searchable' => true,
                                        'pagination' => [ 'enabled' => false ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                ! $status['is_pro'] ? [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '20px',
                    'items'   => $this->benefit_cards( $locked_modules, __( 'Upgrade For This Feature', 'subscriptionpro' ) ),
                ] : [
                    'type'  => 'card',
                    'title' => __( 'Ready for a higher tier?', 'subscriptionpro' ),
                    'icon'  => 'dashicons-chart-line',
                    'data'  => [
                        [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Scale your license when your site or client footprint grows', 'subscriptionpro' ),
                            'message'    => __( 'If you need more sites, agency-style usage, or a higher plan tier, use the upgrade path below. Your current status remains visible on the Subscription page.', 'subscriptionpro' ),
                            'actions'    => [
                                [
                                    'type'         => 'button',
                                    'text'         => __( 'See Higher Plans', 'subscriptionpro' ),
                                    'button_style' => 'primary',
                                    'url'          => $status['upgrade_url'],
                                    'target'       => '_blank',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [ 'enable' => false ],
        ];
    }
}
