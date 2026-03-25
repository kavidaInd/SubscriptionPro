<?php
/**
 * Subscriber portal settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscriber_dashboard\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriberDashboardSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings = $this->settings->get_module_settings( 'subscriber_dashboard' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-subscriber-portal-settings',
            'page_slug' => 'subscriber-portal-settings',
            'class'     => 'subscriptionpro-subscriber-portal-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Subscriber Portal Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Choose which sections customers can access, which actions they can trigger, and how the account portal should behave when embedded with the shortcode.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Portal Dashboard', 'subscriptionpro' ), $this->get_page_url( 'subscriber-portal-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'visibility' => [
                            'title' => __( 'Visibility', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-eye',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Portal Visibility Controls', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-eye',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Core Experience', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-window-maximize',
                                            'data'  => [
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_enabled', 'label' => __( 'Enable subscriber portal shortcode', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_enabled'] ), 'description' => __( 'When disabled, the shortcode should be treated as unavailable until you re-enable the portal.', 'subscriptionpro' ) ],
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_show_usage_summary', 'label' => __( 'Show overview and usage summary cards', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_show_usage_summary'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_show_license_keys', 'label' => __( 'Show license keys tab', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_show_license_keys'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_show_billing_portal', 'label' => __( 'Show billing portal tab', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_show_billing_portal'] ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'actions' => [
                            'title' => __( 'Actions', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-bolt',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Customer-Initiated Actions', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-hand-pointer',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Subscription Controls', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-repeat',
                                            'data'  => [
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_allow_pause_requests', 'label' => __( 'Allow pause requests from the dashboard', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_allow_pause_requests'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_allow_cancel_requests', 'label' => __( 'Allow cancel-at-period-end requests from the dashboard', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_allow_cancel_requests'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_allow_plan_changes', 'label' => __( 'Allow self-service plan changes', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_allow_plan_changes'] ), 'description' => __( 'Subscribers can switch to another active plan and choose whether the change happens immediately or at the next renewal.', 'subscriptionpro' ) ],
                                                [ 'type' => 'toggle', 'name' => 'subscriber_dashboard_enable_retention_offers', 'label' => __( 'Show save offers before cancellation', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_enable_retention_offers'] ), 'description' => __( 'Adds pause and downgrade alternatives in the subscription panel before the final cancellation action is triggered.', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                        [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'warning',
                                            'title'      => __( 'Action Scope', 'subscriptionpro' ),
                                            'message'    => __( 'These controls affect the buttons and save flows customers see in the Subscriptions tab. They do not remove admin-side billing controls or manual recovery actions.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'usage' => [
                            'title' => __( 'Usage', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-code',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Shortcode Instructions', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-book-open',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Paste This Shortcode On A Page', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-code',
                                            'data'  => [
                                                [
                                                    'type'        => 'text',
                                                    'name'        => 'subscriber_dashboard_shortcode_display',
                                                    'label'       => __( 'Portal Shortcode', 'subscriptionpro' ),
                                                    'value'       => '[subscriptionpro_account_dashboard]',
                                                    'readonly'    => true,
                                                    'description' => __( 'Add this shortcode to any WordPress page where subscribers should manage their account.', 'subscriptionpro' ),
                                                ],
                                                [
                                                    'type'  => 'list',
                                                    'items' => [
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Best used on a dedicated page like Account, Portal, or Manage Subscription.', 'subscriptionpro' ) ],
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'If the page already has a theme heading, you can use `show_title="no"` to keep the customer view compact.', 'subscriptionpro' ) ],
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use `default_tab="invoices"` or another supported tab when you want to deep-link customers into a specific section.', 'subscriptionpro' ) ],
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
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-subscriber-dashboard-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_subscriber_dashboard_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Portal Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
