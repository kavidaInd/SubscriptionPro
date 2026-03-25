<?php
/**
 * Subscriber portal admin dashboard page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\subscriber_dashboard\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SubscriberDashboardAdminPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings = $this->settings->get_module_settings( 'subscriber_dashboard' );
        $portal_enabled = ! empty( $settings['subscriber_dashboard_enabled'] );
        $tab_matrix = [
            [
                'tab'    => esc_html__( 'Overview', 'subscriptionpro' ),
                'status' => [
                    'content' => esc_html__( 'Always available', 'subscriptionpro' ),
                    'class'   => 'success',
                ],
                'notes'  => esc_html__( 'Shows account summary, current plan context, and quick status widgets.', 'subscriptionpro' ),
            ],
            [
                'tab'    => esc_html__( 'License Keys', 'subscriptionpro' ),
                'status' => [
                    'content' => ! empty( $settings['subscriber_dashboard_show_license_keys'] ) ? esc_html__( 'Enabled', 'subscriptionpro' ) : esc_html__( 'Hidden', 'subscriptionpro' ),
                    'class'   => ! empty( $settings['subscriber_dashboard_show_license_keys'] ) ? 'success' : 'secondary',
                ],
                'notes'  => esc_html__( 'Useful when License Manager is active and customers need activation control.', 'subscriptionpro' ),
            ],
            [
                'tab'    => esc_html__( 'Billing Portal', 'subscriptionpro' ),
                'status' => [
                    'content' => ! empty( $settings['subscriber_dashboard_show_billing_portal'] ) ? esc_html__( 'Enabled', 'subscriptionpro' ) : esc_html__( 'Hidden', 'subscriptionpro' ),
                    'class'   => ! empty( $settings['subscriber_dashboard_show_billing_portal'] ) ? 'success' : 'secondary',
                ],
                'notes'  => esc_html__( 'Falls back to in-app billing profile management when the active gateway has no hosted portal.', 'subscriptionpro' ),
            ],
            [
                'tab'    => esc_html__( 'Support Tickets', 'subscriptionpro' ),
                'status' => [
                    'content' => esc_html__( 'Module-driven', 'subscriptionpro' ),
                    'class'   => 'info',
                ],
                'notes'  => esc_html__( 'Appears automatically when the Support Tickets module is enabled.', 'subscriptionpro' ),
            ],
        ];

        $enabled_sections = array_filter(
            [
                ! empty( $settings['subscriber_dashboard_show_usage_summary'] ),
                ! empty( $settings['subscriber_dashboard_show_billing_portal'] ),
                ! empty( $settings['subscriber_dashboard_show_license_keys'] ),
                ! empty( $settings['subscriber_dashboard_allow_pause_requests'] ),
                ! empty( $settings['subscriber_dashboard_allow_cancel_requests'] ),
            ]
        );

        $frontend_page_url = home_url( '/' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-subscriber-portal-dashboard',
            'page_slug' => 'subscriber-portal-dashboard',
            'class'     => 'subscriptionpro-subscriber-portal-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Subscriber Portal', 'subscriptionpro' ),
                'subtitle' => __( 'Control what customers can see in their self-service account dashboard and give your team a clear deployment guide for the shortcode.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-id-card',
                'actions'  => [
                    $this->create_url_button( __( 'Portal Settings', 'subscriptionpro' ), $this->get_page_url( 'subscriber-portal-settings' ), 'primary', 'fa-solid fa-sliders' ),
                ],
            ],
            'data'      => array_values( array_filter( [
                ! $portal_enabled ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'The Subscriber Portal Is Currently Disabled', 'subscriptionpro' ),
                    'message'    => __( 'The shortcode is registered, but customers will not be able to access the portal until you enable it in the portal settings page.', 'subscriptionpro' ),
                    'actions'    => [
                        $this->create_url_button( __( 'Enable Portal', 'subscriptionpro' ), $this->get_page_url( 'subscriber-portal-settings' ), 'primary', 'fa-solid fa-sliders' ),
                    ],
                ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Portal Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-gauge-high',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Portal Status', 'subscriptionpro' ), 'value' => ! empty( $settings['subscriber_dashboard_enabled'] ) ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ), 'icon' => 'fa-solid fa-toggle-on', 'class' => ! empty( $settings['subscriber_dashboard_enabled'] ) ? 'success' : 'warning' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Visible Controls', 'subscriptionpro' ), 'value' => count( $enabled_sections ) . '/5', 'icon' => 'fa-solid fa-eye', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Shortcode', 'subscriptionpro' ), 'value' => '[subscriptionpro_account_dashboard]', 'icon' => 'fa-solid fa-code', 'class' => 'secondary' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Access Model', 'subscriptionpro' ), 'value' => __( 'Login Required', 'subscriptionpro' ), 'icon' => 'fa-solid fa-user-lock', 'class' => 'secondary' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'overview' => [
                            'title' => __( 'Overview', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-columns',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Customer Experience', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-users-viewfinder',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Enabled Customer Panels', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-list-check',
                                            'data'  => [
                                                [
                                                    'type'  => 'list',
                                                    'items' => [
                                                        [ 'icon' => ! empty( $settings['subscriber_dashboard_show_usage_summary'] ) ? 'fa-solid fa-check' : 'fa-solid fa-xmark', 'text' => __( 'Usage summary cards in the overview area', 'subscriptionpro' ) ],
                                                        [ 'icon' => ! empty( $settings['subscriber_dashboard_show_license_keys'] ) ? 'fa-solid fa-check' : 'fa-solid fa-xmark', 'text' => __( 'License key and activation management tab', 'subscriptionpro' ) ],
                                                        [ 'icon' => ! empty( $settings['subscriber_dashboard_show_billing_portal'] ) ? 'fa-solid fa-check' : 'fa-solid fa-xmark', 'text' => __( 'Hosted billing portal handoff tab', 'subscriptionpro' ) ],
                                                        [ 'icon' => ! empty( $settings['subscriber_dashboard_allow_pause_requests'] ) ? 'fa-solid fa-check' : 'fa-solid fa-xmark', 'text' => __( 'Pause actions for eligible subscriptions', 'subscriptionpro' ) ],
                                                        [ 'icon' => ! empty( $settings['subscriber_dashboard_allow_cancel_requests'] ) ? 'fa-solid fa-check' : 'fa-solid fa-xmark', 'text' => __( 'Cancel-at-period-end requests from the customer dashboard', 'subscriptionpro' ) ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Portal Integration Matrix', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-table-list',
                                            'data'  => [
                                                [
                                                    'type'        => 'data-table',
                                                    'id'          => 'subscriptionpro-subscriber-portal-tab-matrix',
                                                    'columns'     => [
                                                        'tab'    => [ 'title' => __( 'Portal Area', 'subscriptionpro' ) ],
                                                        'status' => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                        'notes'  => [ 'title' => __( 'Notes', 'subscriptionpro' ) ],
                                                    ],
                                                    'data'        => $tab_matrix,
                                                    'searchable'  => false,
                                                    'pagination'  => [ 'enabled' => false ],
                                                    'empty_state' => [ 'title' => __( 'Portal integration details are not available.', 'subscriptionpro' ) ],
                                                ],
                                            ],
                                        ],
                                        [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Frontend Access Rule', 'subscriptionpro' ),
                                            'message'    => __( 'The account dashboard renders only for signed-in users. Logged-out visitors see a guided login prompt instead of sensitive billing data.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'shortcode' => [
                            'title' => __( 'Shortcode Guide', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-code',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'How To Publish The Portal', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-rocket',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Recommended Setup', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-circle-info',
                                            'data'  => [
                                                [ 'type' => 'text', 'name' => 'subscriber_dashboard_shortcode_default', 'label' => __( 'Default Shortcode', 'subscriptionpro' ), 'value' => '[subscriptionpro_account_dashboard]', 'readonly' => true ],
                                                [
                                                    'type'  => 'list',
                                                    'items' => [
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Create a dedicated page such as Account, Customer Portal, or Billing Center.', 'subscriptionpro' ) ],
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Place the shortcode in the page content exactly once so assets and AJAX only load where needed.', 'subscriptionpro' ) ],
                                                        [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Link subscribers to that page from your navigation, onboarding emails, or post-checkout thank-you screen.', 'subscriptionpro' ) ],
                                                    ],
                                                ],
                                            ],
                                            'footer' => [
                                                'type'      => 'button-group',
                                                'alignment' => 'left',
                                                'buttons'   => [
                                                    $this->create_url_button( __( 'Open Portal Settings', 'subscriptionpro' ), $this->get_page_url( 'subscriber-portal-settings' ), 'primary', 'fa-solid fa-sliders' ),
                                                ],
                                            ],
                                        ],
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Optional Attributes', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-sliders',
                                            'data'  => [
                                                [ 'type' => 'text', 'name' => 'subscriber_dashboard_shortcode_custom', 'label' => __( 'Custom Example', 'subscriptionpro' ), 'value' => '[subscriptionpro_account_dashboard default_tab="invoices" show_title="yes"]', 'readonly' => true ],
                                                [
                                                    'type'  => 'list',
                                                    'items' => [
                                                        [ 'icon' => 'fa-solid fa-angle-right', 'text' => __( '`default_tab` accepts overview, subscriptions, invoices, license_keys, payment_methods, billing_portal, or profile.', 'subscriptionpro' ) ],
                                                        [ 'icon' => 'fa-solid fa-angle-right', 'text' => __( '`show_title="no"` hides the hero banner when you want the page to inherit the theme heading instead.', 'subscriptionpro' ) ],
                                                        [ 'icon' => 'fa-solid fa-angle-right', 'text' => sprintf( __( 'Suggested portal page URL: %s', 'subscriptionpro' ), esc_html( $frontend_page_url ) ) ],
                                                    ],
                                                ],
                                            ],
                                            'footer' => [
                                                'type'      => 'button-group',
                                                'alignment' => 'left',
                                                'buttons'   => [
                                                    $this->create_url_button( __( 'Review Overview Tab', 'subscriptionpro' ), $this->get_page_url( 'subscriber-portal-dashboard' ), 'secondary', 'fa-solid fa-table-columns' ),
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ] ) ),
        ];
    }
}
