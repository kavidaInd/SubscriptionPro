<?php
/**
 * PayPal settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paypal\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayPalSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings    = $this->settings->get_module_settings( 'paypal' );
        $billing     = $this->settings->get_module_settings( 'billing' );
        $webhook_url = home_url( '/subscriptionpro/webhook/paypal/' );
        $is_sandbox  = ! empty( $settings['paypal_sandbox_mode'] );

        $page_data = [
            empty( $billing['billing_gateway_paypal_enabled'] )
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'PayPal Is Disabled In Billing Core', 'subscriptionpro' ),
                    'message'    => __( 'The PayPal module is ready, but subscriber checkout will stay hidden until PayPal is enabled in Billing Settings → Gateways.', 'subscriptionpro' ),
                    'actions'    => [
                        $this->create_url_button( __( 'Open Billing Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'fa-solid fa-sliders' ),
                    ],
                ]
                : null,
            $is_sandbox
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'PayPal Sandbox Mode Is Active', 'subscriptionpro' ),
                    'message'    => __( 'All API requests and Smart Button sessions currently target the PayPal sandbox environment.', 'subscriptionpro' ),
                ]
                : null,
            [
                'type'  => 'section',
                'title' => __( 'Gateway Workspace', 'subscriptionpro' ),
                'icon'  => 'fa-brands fa-paypal',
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
                                            'name'        => 'paypal_client_id',
                                            'label'       => __( 'Client ID', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paypal_client_id'] ?? '' ),
                                            'description' => __( 'Use the REST application client ID from your PayPal developer app.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paypal_client_secret',
                                            'label'       => __( 'Client Secret', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paypal_client_secret'] ?? '' ),
                                            'description' => __( 'Stored in the shared SubscriptionPro settings layer and used only for server-to-server API calls.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paypal_webhook_id',
                                            'label'       => __( 'Webhook ID', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['paypal_webhook_id'] ?? '' ),
                                            'description' => __( 'Paste the webhook identifier created in the PayPal developer dashboard so incoming events can be verified.', 'subscriptionpro' ),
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
                                            'name'        => 'paypal_sandbox_mode',
                                            'label'       => __( 'Sandbox Mode', 'subscriptionpro' ),
                                            'value'       => $is_sandbox,
                                            'description' => __( 'Switch between the sandbox and live PayPal API environments.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'toggle',
                                            'name'        => 'paypal_smart_buttons_enabled',
                                            'label'       => __( 'Enable Smart Buttons', 'subscriptionpro' ),
                                            'value'       => ! empty( $settings['paypal_smart_buttons_enabled'] ),
                                            'description' => __( 'Keep this enabled to render the native PayPal subscription buttons on frontend checkout pages.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'paypal_webhook_url_display',
                                            'label'       => __( 'Webhook URL', 'subscriptionpro' ),
                                            'value'       => $webhook_url,
                                            'readonly'    => true,
                                            'description' => __( 'Register this endpoint in your PayPal app so billing and payment events sync back into SubscriptionPro.', 'subscriptionpro' ),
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
                        'title' => __( 'How PayPal Hooks Into Billing Core', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-link',
                        'data'  => [
                            [
                                'type'  => 'list',
                                'items' => [
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'PayPal webhook events are logged by the shared billing webhook controller before the module processes them.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Completed sales are recorded through the billing engine so invoices, renewals, and dunning metadata stay in a single lifecycle.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Failed subscription payments move the linked subscription into past-due status and immediately join the billing dunning cycle.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use `[subscriptionpro_paypal_button plan=\"slug\"]` on a pricing or checkout page to render the native PayPal button experience.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-paypal-settings',
            'page_slug' => 'paypal-settings',
            'class'     => 'subscriptionpro-paypal-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'PayPal Gateway', 'subscriptionpro' ),
                'subtitle' => __( 'Manage PayPal API credentials, sandbox mode, webhook verification, and Smart Button checkout from the shared SubscriptionPro admin shell.', 'subscriptionpro' ),
                'icon'     => 'fa-brands fa-paypal',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                    $this->create_ajax_button( __( 'Test Connection', 'subscriptionpro' ), 'subscriptionpro_paypal_test_connection', [], 'primary', 'fa-solid fa-plug' ),
                ],
            ],
            'data'      => array_values( array_filter( $page_data ) ),
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-paypal-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_paypal_save_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save PayPal Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
