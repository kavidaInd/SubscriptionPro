<?php
/**
 * Paddle settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paddle\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaddleSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings    = $this->settings->get_module_settings( 'paddle' );
        $billing     = $this->settings->get_module_settings( 'billing' );
        $webhook_url = home_url( '/subscriptionpro/webhook/paddle/' );
        $is_sandbox  = ! empty( $settings['paddle_sandbox_mode'] );

        $page_data = [
            empty( $billing['billing_gateway_paddle_enabled'] )
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'Paddle Is Disabled In Billing Core', 'subscriptionpro' ),
                    'message'    => __( 'The Paddle module is installed and ready, but checkout stays hidden until Paddle is enabled in Billing Settings → Gateways.', 'subscriptionpro' ),
                    'actions'    => [
                        $this->create_url_button( __( 'Open Billing Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                    ],
                ]
                : null,
            $is_sandbox
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'Paddle Sandbox Mode Is Active', 'subscriptionpro' ),
                    'message'    => __( 'API requests and overlay checkout sessions are currently targeting the Paddle sandbox environment.', 'subscriptionpro' ),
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
                                            'name'        => 'paddle_seller_id',
                                            'label'       => __( 'Seller ID', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paddle_seller_id'] ?? '' ),
                                            'description' => __( 'Your Paddle seller identifier for the active environment.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paddle_api_key',
                                            'label'       => __( 'API Key', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paddle_api_key'] ?? '' ),
                                            'description' => __( 'Used for server-to-server API calls to create customers, prices, subscriptions, and credits.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paddle_client_token',
                                            'label'       => __( 'Client Token', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paddle_client_token'] ?? '' ),
                                            'description' => __( 'Used by Paddle.js to launch the overlay checkout on frontend pages.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paddle_webhook_secret',
                                            'label'       => __( 'Webhook Secret', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paddle_webhook_secret'] ?? '' ),
                                            'description' => __( 'Used to validate the Paddle-Signature header on inbound webhook events.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                            [
                                'span'      => 5,
                                'component' => [
                                    'type'  => 'card',
                                    'title' => __( 'Runtime Controls', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-sliders',
                                    'data'  => [
                                        [
                                            'type'        => 'toggle',
                                            'name'        => 'paddle_sandbox_mode',
                                            'label'       => __( 'Sandbox Mode', 'subscriptionpro' ),
                                            'value'       => $is_sandbox,
                                            'description' => __( 'Switch between the Paddle sandbox and production environments.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paddle_webhook_url_display',
                                            'label'       => __( 'Webhook URL', 'subscriptionpro' ),
                                            'value'       => $webhook_url,
                                            'readonly'    => true,
                                            'description' => __( 'Use this endpoint in your Paddle notification settings so transaction and subscription events sync into SubscriptionPro.', 'subscriptionpro' ),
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
                        'title' => __( 'How Paddle Hooks Into Billing Core', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-link',
                        'data'  => [
                            [
                                'type'  => 'list',
                                'items' => [
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Checkout sessions are created through the Paddle module but local subscriptions and invoices are still recorded through the shared billing engine.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Webhook events update the same billing subscription lifecycle used by the other gateways, including past-due and cancelled states.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'The `[subscriptionpro_paddle_checkout plan=\"slug\"]` shortcode opens Paddle overlay checkout with plan-specific pricing from the billing tables.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-paddle-settings',
            'page_slug' => 'paddle-settings',
            'class'     => 'subscriptionpro-paddle-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Paddle Gateway', 'subscriptionpro' ),
                'subtitle' => __( 'Manage Paddle credentials, environment mode, and webhook verification from the shared SubscriptionPro billing shell.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-credit-card',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                    $this->create_ajax_button( __( 'Test Connection', 'subscriptionpro' ), 'subscriptionpro_paddle_test_connection', [], 'primary', 'fa-solid fa-plug' ),
                ],
            ],
            'data'      => array_values( array_filter( $page_data ) ),
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-paddle-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_paddle_save_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Paddle Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
