<?php

namespace SubscriptionPro\modules\upgrade_manager\pages;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class UpgradeManagerSettings extends UpgradeManagerPage {

    public function get_scheme( $context ): array {
        $nonce = $this->create_nonce( 'subscriptionpro_admin_nonce' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-upgrade-manager-settings',
            'page_slug' => 'upgrade-manager-settings',
            'header'    => [
                'title'    => __( 'License & Upgrade Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Control how the framework presents license nudges and which pricing, billing, or support URLs the license center uses.', 'subscriptionpro' ),
                'actions'  => [
                    $this->create_url_button( __( 'Back to Dashboard', 'subscriptionpro' ), $this->get_page_url( 'upgrade-manager' ), 'secondary', 'dashicons-arrow-left-alt' ),
                    $this->create_ajax_button( __( 'Refresh License Status', 'subscriptionpro' ), 'subscriptionpro_upgrade_manager_refresh_status', [], 'secondary', 'dashicons-update' ),
                ],
            ],
            'data'      => [
                [
                    'type'  => 'card',
                    'title' => __( 'Behavior', 'subscriptionpro' ),
                    'icon'  => 'dashicons-admin-settings',
                    'data'  => [
                        [
                            'type'      => 'toggle',
                            'name'      => 'upgrade_manager_show_inline_nudges',
                            'label'     => __( 'Show inline upgrade nudges on licensed actions', 'subscriptionpro' ),
                            'value'     => (bool) $this->get_setting( 'upgrade_manager_show_inline_nudges', true ),
                            'help_text' => __( 'When enabled, free users still see contextual upgrade hints inside licensed actions instead of a silent block.', 'subscriptionpro' ),
                        ],
                    ],
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Commercial Links', 'subscriptionpro' ),
                    'icon'  => 'dashicons-admin-links',
                    'data'  => [
                        [
                            'type'        => 'text',
                            'name'        => 'upgrade_manager_external_upgrade_url',
                            'label'       => __( 'Pricing / upgrade URL', 'subscriptionpro' ),
                            'value'       => (string) $this->get_setting( 'upgrade_manager_external_upgrade_url', \SubscriptionPro\support\UpgradeManager::EXTERNAL_UPGRADE_URL ),
                            'placeholder' => 'https://subscriptionpro.in/',
                        ],
                        [
                            'type'        => 'text',
                            'name'        => 'upgrade_manager_billing_portal_url',
                            'label'       => __( 'Billing portal URL override', 'subscriptionpro' ),
                            'value'       => (string) $this->get_setting( 'upgrade_manager_billing_portal_url', '' ),
                            'placeholder' => 'https://subscriptionpro.in/account',
                            'help_text'   => __( 'Used when the license provider does not return a billing or account-management URL for the current subscription.', 'subscriptionpro' ),
                        ],
                        [
                            'type'        => 'text',
                            'name'        => 'upgrade_manager_support_url',
                            'label'       => __( 'Support URL', 'subscriptionpro' ),
                            'value'       => (string) $this->get_setting( 'upgrade_manager_support_url', 'https://subscriptionpro.in/' ),
                            'placeholder' => 'https://subscriptionpro.in/',
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'upgrade-manager-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_upgrade_manager_settings',
                'nonce'  => $nonce,
                'submit' => [
                    'text'         => __( 'Save Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'dashicons-saved',
                ],
            ],
        ];
    }
}
