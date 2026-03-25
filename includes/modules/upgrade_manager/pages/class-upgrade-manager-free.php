<?php

namespace SubscriptionPro\modules\upgrade_manager\pages;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class UpgradeManagerFree extends UpgradeManagerPage {

    public function get_scheme( $context ): array {
        $status         = $this->license_status();
        $locked_modules = $this->free_locked_modules();
        $nonce          = $this->create_nonce( 'subscriptionpro_admin_nonce' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-upgrade-manager-free',
            'page_slug' => 'upgrade-manager-free',
            'header'    => [
                'title'    => __( 'Free Mode & License Activation', 'subscriptionpro' ),
                'subtitle' => __( 'Understand the free framework mode, see what a license unlocks, and activate an existing license from one place.', 'subscriptionpro' ),
                'badge'    => $this->status_badge( $status ),
                'actions'  => [
                    $this->create_url_button( __( 'License Dashboard', 'subscriptionpro' ), $this->get_page_url( 'upgrade-manager' ), 'secondary', 'dashicons-awards' ),
                    $this->create_ajax_button( __( 'Refresh Status', 'subscriptionpro' ), 'subscriptionpro_upgrade_manager_refresh_status', [], 'secondary', 'dashicons-update' ),
                    $this->create_url_button( __( 'View Pricing', 'subscriptionpro' ), $status['upgrade_url'], 'primary', 'dashicons-external' ),
                ],
            ],
            'data'      => [
                [
                    'type'       => 'alert-box',
                    'alert_type' => $status['is_pro'] ? 'success' : 'warning',
                    'title'      => $status['is_pro']
                        ? __( 'A license is already active on this site', 'subscriptionpro' )
                        : sprintf( __( 'Free mode: %d licensed modules are still locked', 'subscriptionpro' ), count( $locked_modules ) ),
                    'message'    => $status['is_pro']
                        ? __( 'This page remains useful if you want to activate a replacement key later, but your current site is already covered by a license.', 'subscriptionpro' )
                        : __( 'Free framework mode remains active, but licensed modules stay locked until a valid key is activated here.', 'subscriptionpro' ),
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Activate Existing License', 'subscriptionpro' ),
                    'icon'  => 'dashicons-admin-network',
                    'data'  => [
                        [
                            'type'        => 'text',
                            'name'        => 'license_key',
                            'label'       => __( 'License key', 'subscriptionpro' ),
                            'value'       => '',
                            'placeholder' => __( 'LIC-XXXX-XXXX-XXXX', 'subscriptionpro' ),
                            'help_text'   => __( 'Paste the license key exactly as it was issued for this product.', 'subscriptionpro' ),
                        ],
                        [
                            'type'        => 'text',
                            'name'        => 'license_email',
                            'label'       => __( 'License email', 'subscriptionpro' ),
                            'value'       => $status['email'],
                            'placeholder' => __( 'name@example.com', 'subscriptionpro' ),
                            'help_text'   => __( 'Use the email address associated with the subscription so activation can be matched correctly.', 'subscriptionpro' ),
                        ],
                    ],
                ],
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '20px',
                    'items'   => $this->benefit_cards( $locked_modules, __( 'Unlock With License', 'subscriptionpro' ) ),
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Locked Licensed Modules', 'subscriptionpro' ),
                    'icon'  => 'dashicons-lock',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-upgrade-manager-free-modules',
                            'columns'    => [
                                'module'      => [ 'title' => __( 'Module', 'subscriptionpro' ) ],
                                'group'       => [ 'title' => __( 'Group', 'subscriptionpro' ), 'width' => '130px' ],
                                'description' => [ 'title' => __( 'Benefit You Unlock', 'subscriptionpro' ) ],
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
            'form'      => [
                'enable' => true,
                'id'     => 'upgrade-manager-activate-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_upgrade_manager_activate_license',
                'nonce'  => $nonce,
                'submit' => [
                    'text'         => __( 'Activate & Validate License', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'dashicons-saved',
                ],
            ],
        ];
    }
}
