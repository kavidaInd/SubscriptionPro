<?php
/**
 * Billing settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BillingSettings extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings     = $this->settings->get_module_settings( 'billing' );
        $stripe       = $this->settings->get_module_settings( 'stripe' );
        $paypal       = $this->settings->get_module_settings( 'paypal' );
        $paddle       = $this->settings->get_module_settings( 'paddle' );
        $razorpay     = $this->settings->get_module_settings( 'razorpay' );
        $mollie       = $this->settings->get_module_settings( 'mollie' );
        $manual       = $this->settings->get_module_settings( 'manual' );
        $gateway_rows = $this->build_gateway_rows( $settings, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-billing-settings',
            'page_slug' => 'billing-settings',
            'class'     => 'subscriptionpro-billing-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Billing Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Manage invoice defaults, tax handling, and dunning behavior for the billing engine.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
                'actions'  => [
                    $this->create_url_button( __( 'Payment Gateways', 'subscriptionpro' ), $this->get_page_url( 'payment-gateways' ), 'secondary', 'fa-solid fa-credit-card' ),
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'gateways' => [
                            'title' => __( 'Gateways', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-credit-card',
                            'data'  => [
                                [
                                    'type'       => 'alert-box',
                                    'alert_type' => 'info',
                                    'title'      => __( 'Gateway Management Moved', 'subscriptionpro' ),
                                    'message'    => __( 'All provider enablement, credentials, webhook endpoints, and payment method availability are now managed in the dedicated Payment Gateways module.', 'subscriptionpro' ),
                                    'actions'    => [
                                        $this->create_url_button( __( 'Open Payment Gateways', 'subscriptionpro' ), $this->get_page_url( 'payment-gateways' ), 'primary', 'fa-solid fa-credit-card' ),
                                    ],
                                ],
                            ],
                        ],
                        'invoices' => [
                            'title' => __( 'Invoices', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-file-invoice-dollar',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Invoice Defaults', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-receipt',
                                    'data'  => [
                                        [
                                            'type'    => 'select',
                                            'name'    => 'billing_currency',
                                            'label'   => __( 'Default Currency', 'subscriptionpro' ),
                                            'value'   => (string) ( $settings['billing_currency'] ?? 'USD' ),
                                            'options' => [
                                                [ 'value' => 'USD', 'label' => 'USD' ],
                                                [ 'value' => 'EUR', 'label' => 'EUR' ],
                                                [ 'value' => 'GBP', 'label' => 'GBP' ],
                                                [ 'value' => 'INR', 'label' => 'INR' ],
                                                [ 'value' => 'AUD', 'label' => 'AUD' ],
                                                [ 'value' => 'CAD', 'label' => 'CAD' ],
                                            ],
                                        ],
                                        [ 'type' => 'text', 'name' => 'billing_invoice_prefix', 'label' => __( 'Invoice Prefix', 'subscriptionpro' ), 'value' => (string) ( $settings['billing_invoice_prefix'] ?? 'INV' ) ],
                                        [ 'type' => 'toggle', 'name' => 'billing_pdf_enabled', 'label' => __( 'Enable PDF Downloads', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_pdf_enabled'] ) ],
                                    ],
                                ],
                            ],
                        ],
                        'recovery' => [
                            'title' => __( 'Tax & Dunning', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-calculator',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'class' => 'subscriptionpro-billing-recovery-card',
                                    'title' => __( 'Collection Controls', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-rotate',
                                    'data'  => [
                                        [ 'type' => 'toggle', 'name' => 'billing_tax_enabled', 'label' => __( 'Enable tax support', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_tax_enabled'] ) ],
                                        [ 'type' => 'text', 'name' => 'billing_dunning_schedule', 'label' => __( 'Dunning Retry Days', 'subscriptionpro' ), 'value' => (string) ( $settings['billing_dunning_schedule'] ?? '3,7,14,21' ), 'description' => __( 'Comma-separated number of days after the first failure. Example: 3,7,14,21', 'subscriptionpro' ) ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-billing-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_billing_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Billing & Gateway Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }

    private function build_gateway_tabs( array $settings, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual, array $gateway_rows ): array {
        return [
            [
                'type' => 'tabs',
                'tabs' => [
                    'gateway-overview' => [
                        'title' => __( 'Overview', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-table-cells-large',
                        'data'  => [
                            [
                                'type'       => 'alert-box',
                                'alert_type' => 'info',
                                'title'      => __( 'Unified Gateway Management', 'subscriptionpro' ),
                                'message'    => __( 'Enable payment methods, review availability, and maintain provider credentials from this single billing settings page. Gateway-specific pages can still be used for deeper operations.', 'subscriptionpro' ),
                            ],
                            [
                                'type'    => 'grid',
                                'columns' => 12,
                                'gap'     => '16px',
                                'items'   => [
                                    [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Enabled Gateways', 'subscriptionpro' ), 'value' => $this->count_enabled_gateways( $settings ), 'icon' => 'fa-solid fa-toggle-on', 'class' => 'success' ] ],
                                    [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Hosted Checkout Options', 'subscriptionpro' ), 'value' => $this->count_hosted_checkout_gateways( $settings ), 'icon' => 'fa-solid fa-arrow-up-right-from-square', 'class' => 'info' ] ],
                                    [ 'span' => 4, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Manual / Offline Support', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_manual_enabled'] ) ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ), 'icon' => 'fa-solid fa-building-columns', 'class' => ! empty( $settings['billing_gateway_manual_enabled'] ) ? 'success' : 'secondary' ] ],
                                ],
                            ],
                            [
                                'type'  => 'card',
                                'title' => __( 'Gateway Availability', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-list-check',
                                'data'  => [
                                    [
                                        'type'       => 'data-table',
                                        'id'         => 'subscriptionpro-billing-gateway-overview',
                                        'columns'    => [
                                            'gateway' => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                                            'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                            'mode'    => [ 'title' => __( 'Mode', 'subscriptionpro' ) ],
                                            'notes'   => [ 'title' => __( 'Notes', 'subscriptionpro' ) ],
                                        ],
                                        'data'       => $gateway_rows,
                                        'searchable' => false,
                                        'pagination' => [ 'enabled' => false ],
                                    ],
                                ],
                            ],
                            [
                                'type'  => 'card',
                                'title' => __( 'Gateway Enablement', 'subscriptionpro' ),
                                'icon'  => 'fa-solid fa-power-off',
                                'data'  => [
                                    [ 'type' => 'toggle', 'name' => 'billing_gateway_stripe_enabled', 'label' => __( 'Enable Stripe', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_stripe_enabled'] ) ],
                                    [ 'type' => 'toggle', 'name' => 'billing_gateway_paypal_enabled', 'label' => __( 'Enable PayPal', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_paypal_enabled'] ) ],
                                    [ 'type' => 'toggle', 'name' => 'billing_gateway_paddle_enabled', 'label' => __( 'Enable Paddle', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_paddle_enabled'] ) ],
                                    [ 'type' => 'toggle', 'name' => 'billing_gateway_razorpay_enabled', 'label' => __( 'Enable Razorpay', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_razorpay_enabled'] ) ],
                                    [ 'type' => 'toggle', 'name' => 'billing_gateway_mollie_enabled', 'label' => __( 'Enable Mollie', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_mollie_enabled'] ) ],
                                    [ 'type' => 'toggle', 'name' => 'billing_gateway_manual_enabled', 'label' => __( 'Enable Manual / Offline Payments', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_manual_enabled'] ) ],
                                ],
                            ],
                        ],
                    ],
                    'gateway-stripe'   => $this->stripe_tab( $stripe ),
                    'gateway-paypal'   => $this->paypal_tab( $paypal ),
                    'gateway-paddle'   => $this->paddle_tab( $paddle ),
                    'gateway-razorpay' => $this->razorpay_tab( $razorpay ),
                    'gateway-mollie'   => $this->mollie_tab( $mollie ),
                    'gateway-manual'   => $this->manual_tab( $manual ),
                ],
            ],
        ];
    }

    private function stripe_tab( array $stripe ): array {
        return [
            'title' => __( 'Stripe', 'subscriptionpro' ),
            'icon'  => 'fa-brands fa-stripe',
            'data'  => [
                [
                    'type'  => 'card',
                    'title' => __( 'Stripe Settings', 'subscriptionpro' ),
                    'icon'  => 'fa-brands fa-stripe',
                    'data'  => [
                        [ 'type' => 'text', 'name' => 'stripe_publishable_key', 'label' => __( 'Publishable Key', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_publishable_key'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'stripe_secret_key', 'label' => __( 'Secret Key', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_secret_key'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'stripe_webhook_secret', 'label' => __( 'Webhook Secret', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_webhook_secret'] ?? '' ) ],
                        [
                            'type'    => 'select',
                            'name'    => 'stripe_mode',
                            'label'   => __( 'Connection Mode', 'subscriptionpro' ),
                            'value'   => (string) ( $stripe['stripe_mode'] ?? 'test' ),
                            'options' => [
                                [ 'value' => 'test', 'label' => __( 'Test', 'subscriptionpro' ) ],
                                [ 'value' => 'live', 'label' => __( 'Live', 'subscriptionpro' ) ],
                            ],
                        ],
                        [ 'type' => 'toggle', 'name' => 'stripe_tax_enabled', 'label' => __( 'Enable Stripe Tax', 'subscriptionpro' ), 'value' => ! empty( $stripe['stripe_tax_enabled'] ) ],
                        [ 'type' => 'toggle', 'name' => 'stripe_express_checkout_enabled', 'label' => __( 'Enable Express Checkout Wallets', 'subscriptionpro' ), 'value' => ! empty( $stripe['stripe_express_checkout_enabled'] ) ],
                        [ 'type' => 'text', 'name' => 'stripe_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/stripe/' ), 'readonly' => true ],
                    ],
                ],
            ],
        ];
    }

    private function paypal_tab( array $paypal ): array {
        return [
            'title' => __( 'PayPal', 'subscriptionpro' ),
            'icon'  => 'fa-brands fa-paypal',
            'data'  => [
                [
                    'type'  => 'card',
                    'title' => __( 'PayPal Settings', 'subscriptionpro' ),
                    'icon'  => 'fa-brands fa-paypal',
                    'data'  => [
                        [ 'type' => 'text', 'name' => 'paypal_client_id', 'label' => __( 'Client ID', 'subscriptionpro' ), 'value' => (string) ( $paypal['paypal_client_id'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'paypal_client_secret', 'label' => __( 'Client Secret', 'subscriptionpro' ), 'value' => (string) ( $paypal['paypal_client_secret'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'paypal_webhook_id', 'label' => __( 'Webhook ID', 'subscriptionpro' ), 'value' => (string) ( $paypal['paypal_webhook_id'] ?? '' ) ],
                        [ 'type' => 'toggle', 'name' => 'paypal_sandbox_mode', 'label' => __( 'Sandbox Mode', 'subscriptionpro' ), 'value' => ! empty( $paypal['paypal_sandbox_mode'] ) ],
                        [ 'type' => 'toggle', 'name' => 'paypal_smart_buttons_enabled', 'label' => __( 'Enable Smart Buttons', 'subscriptionpro' ), 'value' => ! empty( $paypal['paypal_smart_buttons_enabled'] ) ],
                        [ 'type' => 'text', 'name' => 'paypal_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/paypal/' ), 'readonly' => true ],
                    ],
                ],
            ],
        ];
    }

    private function paddle_tab( array $paddle ): array {
        return [
            'title' => __( 'Paddle', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-credit-card',
            'data'  => [
                [
                    'type'  => 'card',
                    'title' => __( 'Paddle Settings', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-credit-card',
                    'data'  => [
                        [ 'type' => 'text', 'name' => 'paddle_seller_id', 'label' => __( 'Seller ID', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_seller_id'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'paddle_api_key', 'label' => __( 'API Key', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_api_key'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'paddle_client_token', 'label' => __( 'Client Token', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_client_token'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'paddle_webhook_secret', 'label' => __( 'Webhook Secret', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_webhook_secret'] ?? '' ) ],
                        [ 'type' => 'toggle', 'name' => 'paddle_sandbox_mode', 'label' => __( 'Sandbox Mode', 'subscriptionpro' ), 'value' => ! empty( $paddle['paddle_sandbox_mode'] ) ],
                        [ 'type' => 'text', 'name' => 'paddle_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/paddle/' ), 'readonly' => true ],
                    ],
                ],
            ],
        ];
    }

    private function razorpay_tab( array $razorpay ): array {
        return [
            'title' => __( 'Razorpay', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-bolt',
            'data'  => [
                [
                    'type'  => 'card',
                    'title' => __( 'Razorpay Settings', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-bolt',
                    'data'  => [
                        [ 'type' => 'text', 'name' => 'razorpay_key_id', 'label' => __( 'Key ID', 'subscriptionpro' ), 'value' => (string) ( $razorpay['razorpay_key_id'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'razorpay_key_secret', 'label' => __( 'Key Secret', 'subscriptionpro' ), 'value' => (string) ( $razorpay['razorpay_key_secret'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'razorpay_webhook_secret', 'label' => __( 'Webhook Secret', 'subscriptionpro' ), 'value' => (string) ( $razorpay['razorpay_webhook_secret'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'razorpay_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/razorpay/' ), 'readonly' => true ],
                    ],
                ],
            ],
        ];
    }

    private function mollie_tab( array $mollie ): array {
        return [
            'title' => __( 'Mollie', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-wallet',
            'data'  => [
                [
                    'type'  => 'card',
                    'title' => __( 'Mollie Settings', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-wallet',
                    'data'  => [
                        [ 'type' => 'text', 'name' => 'mollie_api_key', 'label' => __( 'API Key', 'subscriptionpro' ), 'value' => (string) ( $mollie['mollie_api_key'] ?? '' ) ],
                        [ 'type' => 'text', 'name' => 'mollie_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/mollie/' ), 'readonly' => true ],
                    ],
                ],
            ],
        ];
    }

    private function manual_tab( array $manual ): array {
        return [
            'title' => __( 'Manual', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-building-columns',
            'data'  => [
                [
                    'type'  => 'card',
                    'title' => __( 'Manual Payment Settings', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-building-columns',
                    'data'  => [
                        [ 'type' => 'textarea', 'name' => 'manual_payment_instructions_html', 'label' => __( 'Payment Instructions', 'subscriptionpro' ), 'value' => (string) ( $manual['manual_payment_instructions_html'] ?? '' ), 'description' => __( 'Shown to customers when they choose manual or offline payment during checkout.', 'subscriptionpro' ) ],
                        [ 'type' => 'text', 'name' => 'manual_payment_confirmation_template_key', 'label' => __( 'Confirmation Template Key', 'subscriptionpro' ), 'value' => (string) ( $manual['manual_payment_confirmation_template_key'] ?? 'manual_payment_pending' ) ],
                    ],
                ],
            ],
        ];
    }

    private function count_enabled_gateways( array $settings ): int {
        $count = 0;

        foreach ( $this->gateway_enablement_map() as $key ) {
            if ( ! empty( $settings[ $key ] ) ) {
                ++$count;
            }
        }

        return $count;
    }

    private function count_hosted_checkout_gateways( array $settings ): int {
        $count = 0;

        foreach ( [ 'billing_gateway_stripe_enabled', 'billing_gateway_paypal_enabled', 'billing_gateway_paddle_enabled', 'billing_gateway_razorpay_enabled', 'billing_gateway_mollie_enabled' ] as $key ) {
            if ( ! empty( $settings[ $key ] ) ) {
                ++$count;
            }
        }

        return $count;
    }

    private function build_gateway_rows( array $settings, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual ): array {
        return [
            $this->gateway_row(
                __( 'Stripe', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_stripe_enabled'] ),
                ucfirst( (string) ( $stripe['stripe_mode'] ?? 'test' ) ),
                ! empty( $stripe['stripe_publishable_key'] ) && ! empty( $stripe['stripe_secret_key'] )
                    ? __( 'Hosted checkout ready. Wallet support can be enabled below.', 'subscriptionpro' )
                    : __( 'Add publishable and secret keys to complete checkout.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'PayPal', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_paypal_enabled'] ),
                ! empty( $paypal['paypal_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Live', 'subscriptionpro' ),
                ! empty( $paypal['paypal_client_id'] ) && ! empty( $paypal['paypal_client_secret'] )
                    ? __( 'Smart Buttons available when enabled.', 'subscriptionpro' )
                    : __( 'Add client credentials and webhook ID.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Paddle', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_paddle_enabled'] ),
                ! empty( $paddle['paddle_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Production', 'subscriptionpro' ),
                ! empty( $paddle['paddle_api_key'] ) && ! empty( $paddle['paddle_client_token'] )
                    ? __( 'Overlay checkout ready.', 'subscriptionpro' )
                    : __( 'Add seller, API, client token, and webhook secret.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Razorpay', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_razorpay_enabled'] ),
                __( 'Live / Test by key', 'subscriptionpro' ),
                ! empty( $razorpay['razorpay_key_id'] ) && ! empty( $razorpay['razorpay_key_secret'] )
                    ? __( 'Hosted checkout ready for market-specific flows.', 'subscriptionpro' )
                    : __( 'Add Razorpay keys and webhook secret.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Mollie', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_mollie_enabled'] ),
                ! empty( $mollie['mollie_api_key'] ) && str_starts_with( (string) $mollie['mollie_api_key'], 'live_' ) ? __( 'Live', 'subscriptionpro' ) : __( 'Test', 'subscriptionpro' ),
                ! empty( $mollie['mollie_api_key'] )
                    ? __( 'Mode auto-detected from key prefix.', 'subscriptionpro' )
                    : __( 'Add a Mollie API key to enable checkout.', 'subscriptionpro' )
            ),
            $this->gateway_row(
                __( 'Manual / Offline', 'subscriptionpro' ),
                ! empty( $settings['billing_gateway_manual_enabled'] ),
                __( 'Offline', 'subscriptionpro' ),
                ! empty( $manual['manual_payment_instructions_html'] )
                    ? __( 'Customers can request offline payment and await approval.', 'subscriptionpro' )
                    : __( 'Add payment instructions shown during checkout.', 'subscriptionpro' )
            ),
        ];
    }

    private function gateway_row( string $name, bool $enabled, string $mode, string $notes ): array {
        return [
            'gateway' => esc_html( $name ),
            'status'  => [
                'content' => esc_html( $enabled ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ) ),
                'class'   => $enabled ? 'status-success' : 'status-secondary',
            ],
            'mode'    => esc_html( $mode ),
            'notes'   => esc_html( $notes ),
        ];
    }

    private function gateway_enablement_map(): array {
        return [
            'billing_gateway_manual_enabled',
            'billing_gateway_stripe_enabled',
            'billing_gateway_paypal_enabled',
            'billing_gateway_paddle_enabled',
            'billing_gateway_razorpay_enabled',
            'billing_gateway_mollie_enabled',
        ];
    }
}
