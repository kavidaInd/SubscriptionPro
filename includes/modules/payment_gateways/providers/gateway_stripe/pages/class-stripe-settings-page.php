<?php
/**
 * Stripe settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_stripe\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StripeSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings    = $this->settings->get_module_settings( 'stripe' );
        $billing     = $this->settings->get_module_settings( 'billing' );
        $webhook_url = home_url( '/subscriptionpro/webhook/stripe/' );
        $mode        = (string) ( $settings['stripe_mode'] ?? 'test' );

        $page_data = [
            empty( $billing['billing_gateway_stripe_enabled'] )
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'Stripe Is Disabled In Billing Core', 'subscriptionpro' ),
                    'message'    => __( 'The Stripe module is installed and ready, but checkout will remain hidden until Stripe is enabled in Billing Settings → Gateways.', 'subscriptionpro' ),
                    'actions'    => [
                        $this->create_url_button( __( 'Open Billing Settings', 'subscriptionpro' ), $this->get_page_url( 'billing-settings' ), 'secondary', 'dashicons-admin-settings' ),
                    ],
                ]
                : null,
            'test' === $mode
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'Stripe Test Mode Is Active', 'subscriptionpro' ),
                    'message'    => __( 'All checkout sessions and API calls are currently expected to use your Stripe test keys.', 'subscriptionpro' ),
                ]
                : null,
            [
                'type'  => 'section',
                'title' => __( 'Gateway Workspace', 'subscriptionpro' ),
                'icon'  => 'dashicons-admin-generic',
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
                                    'icon'  => 'dashicons-lock',
                                    'data'  => [
                                        [
                                            'type'        => 'text',
                                            'name'        => 'stripe_secret_key',
                                            'label'       => __( 'Secret Key', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['stripe_secret_key'] ?? '' ),
                                            'description' => __( 'Use your Stripe secret key. The value is stored in the shared module settings store.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'stripe_publishable_key',
                                            'label'       => __( 'Publishable Key', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['stripe_publishable_key'] ?? '' ),
                                            'description' => __( 'Used by the checkout shortcode to initialize Stripe.js on the frontend.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'stripe_webhook_secret',
                                            'label'       => __( 'Webhook Secret', 'subscriptionpro' ),
                                            'value'       => (string) ( $settings['stripe_webhook_secret'] ?? '' ),
                                            'description' => __( 'Paste the signing secret from your Stripe webhook endpoint so incoming events can be verified.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                            [
                                'span'      => 5,
                                'component' => [
                                    'type'  => 'card',
                                    'title' => __( 'Runtime Controls', 'subscriptionpro' ),
                                    'icon'  => 'dashicons-controls-repeat',
                                    'data'  => [
                                        [
                                            'type'    => 'select',
                                            'name'    => 'stripe_mode',
                                            'label'   => __( 'Connection Mode', 'subscriptionpro' ),
                                            'value'   => $mode,
                                            'options' => [
                                                [ 'value' => 'test', 'label' => __( 'Test', 'subscriptionpro' ) ],
                                                [ 'value' => 'live', 'label' => __( 'Live', 'subscriptionpro' ) ],
                                            ],
                                        ],
                                        [
                                            'type'        => 'toggle',
                                            'name'        => 'stripe_tax_enabled',
                                            'label'       => __( 'Enable Stripe Tax', 'subscriptionpro' ),
                                            'value'       => ! empty( $settings['stripe_tax_enabled'] ),
                                            'description' => __( 'When enabled, new Stripe checkout sessions request automatic tax calculation.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'toggle',
                                            'name'        => 'stripe_express_checkout_enabled',
                                            'label'       => __( 'Enable Express Checkout Wallets', 'subscriptionpro' ),
                                            'value'       => ! empty( $settings['stripe_express_checkout_enabled'] ),
                                            'description' => __( 'Allow Stripe Checkout to surface Apple Pay, Google Pay, Link, and other eligible accelerated checkout options on supported browsers and devices.', 'subscriptionpro' ),
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'stripe_webhook_url_display',
                                            'label'       => __( 'Webhook URL', 'subscriptionpro' ),
                                            'value'       => $webhook_url,
                                            'readonly'    => true,
                                            'description' => __( 'Use this endpoint in your Stripe dashboard webhook configuration.', 'subscriptionpro' ),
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
                'icon'  => 'dashicons-info-outline',
                'data'  => [
                    [
                        'type'  => 'card',
                        'title' => __( 'How Stripe Hooks Into Billing Core', 'subscriptionpro' ),
                        'icon'  => 'dashicons-admin-links',
                        'data'  => [
                            [
                                'type'  => 'list',
                                'items' => [
                                    [ 'icon' => 'dashicons-yes-alt', 'text' => __( 'Webhook events are logged through the shared billing webhook event table before processing.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'dashicons-yes-alt', 'text' => __( 'Successful invoice events are recorded through the billing engine so renewals, invoices, and dunning state stay in one flow.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'dashicons-yes-alt', 'text' => __( 'Stripe payment methods are stored in the native billing payment method table for later retry support.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'dashicons-yes-alt', 'text' => __( 'The `[subscriptionpro_checkout plan=\"slug\"]` shortcode opens Stripe Checkout using your configured publishable key.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'dashicons-yes-alt', 'text' => __( 'With Express Checkout enabled, Stripe can show Apple Pay, Google Pay, and Link automatically when the customer browser and your Stripe account support those wallet methods.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-stripe-settings',
            'page_slug' => 'stripe-settings',
            'class'     => 'subscriptionpro-stripe-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Stripe Gateway', 'subscriptionpro' ),
                'subtitle' => __( 'Manage Stripe credentials, webhook delivery, and checkout behavior through the shared SubscriptionPro admin shell.', 'subscriptionpro' ),
                'icon'     => 'dashicons-credit-card',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'dashicons-arrow-left-alt' ),
                    $this->create_ajax_button( __( 'Test Connection', 'subscriptionpro' ), 'subscriptionpro_stripe_test_connection', [], 'primary', 'dashicons-update' ),
                ],
            ],
            'data'      => array_values( array_filter( $page_data ) ),
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-stripe-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_stripe_save_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Stripe Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'dashicons-saved',
                ],
            ],
        ];
    }
}
