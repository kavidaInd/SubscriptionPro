<?php
/**
 * Razorpay settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_razorpay\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RazorpaySettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings    = $this->settings->get_module_settings( 'razorpay' );
        $billing     = $this->settings->get_module_settings( 'billing' );
        $webhook_url = home_url( '/subscriptionpro/webhook/razorpay/' );

        $page_data = [
            empty( $billing['billing_gateway_razorpay_enabled'] )
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'Razorpay Is Disabled In Billing Core', 'subscriptionpro' ),
                    'message'    => __( 'The Razorpay module is installed and ready, but checkout stays hidden until Razorpay is enabled in Billing Settings → Gateways.', 'subscriptionpro' ),
                    'actions'    => [
                        $this->create_url_button( __( 'Open Billing Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                    ],
                ]
                : null,
            [
                'type'  => 'section',
                'title' => __( 'Gateway Workspace', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-credit-card',
                'data'  => [
                    [
                        'type'    => 'grid',
                        'columns' => 12,
                        'gap'     => '20px',
                        'items'   => [
                            [
                                'span'      => 7,
                                'component' => [
                                    'type'  => 'card',
                                    'title' => __( 'API Credentials', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-key',
                                    'data'  => [
                                        [
                                            'type'        => 'text',
                                            'name'        => 'razorpay_key_id',
                                            'label'       => __( 'Key ID', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['razorpay_key_id'] ?? '' ),
                                            'description' => __( 'Public key used by Razorpay Checkout.js on the frontend.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'razorpay_key_secret',
                                            'label'       => __( 'Key Secret', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['razorpay_key_secret'] ?? '' ),
                                            'description' => __( 'Private key used for server-to-server API calls and payment signature verification.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'razorpay_webhook_secret',
                                            'label'       => __( 'Webhook Secret', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['razorpay_webhook_secret'] ?? '' ),
                                            'description' => __( 'Used to validate the X-Razorpay-Signature header on inbound webhook events.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                            [
                                'span'      => 5,
                                'component' => [
                                    'type'  => 'card',
                                    'title' => __( 'Webhook Endpoint', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-link',
                                    'data'  => [
                                        [
                                            'type'        => 'text',
                                            'name'        => 'razorpay_webhook_url_display',
                                            'label'       => __( 'Webhook URL', 'subscriptionpro' ),
                                            'value'       => $webhook_url,
                                            'readonly'    => true,
                                            'description' => __( 'Use this endpoint in your Razorpay webhook settings so subscription and payment events sync into SubscriptionPro.', 'subscriptionpro' ),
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
                'title' => __( 'Integration Notes', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-circle-info',
                'data'  => [
                    [
                        'type'  => 'card',
                        'title' => __( 'How Razorpay Hooks Into Billing Core', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-link',
                        'data'  => [
                            [
                                'type'  => 'list',
                                'items' => [
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Razorpay subscription creation still records a local billing subscription through the shared billing engine.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Captured payments and subscription lifecycle events flow back into the same invoice and status pipeline used by the other gateways.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use `[subscriptionpro_razorpay_checkout plan=\"slug\"]` to render a native Razorpay checkout launcher for a plan.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-razorpay-settings',
            'page_slug' => 'razorpay-settings',
            'class'     => 'subscriptionpro-razorpay-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Razorpay Gateway', 'subscriptionpro' ),
                'subtitle' => __( 'Manage Razorpay keys, webhook verification, and checkout behavior from the shared SubscriptionPro billing shell.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-credit-card',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                    $this->create_ajax_button( __( 'Test Connection', 'subscriptionpro' ), 'subscriptionpro_razorpay_test_connection', [], 'primary', 'fa-solid fa-plug' ),
                ],
            ],
            'data'      => array_values( array_filter( $page_data ) ),
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-razorpay-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_razorpay_save_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Razorpay Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
