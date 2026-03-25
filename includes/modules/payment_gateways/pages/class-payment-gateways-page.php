<?php
/**
 * Unified payment gateways page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\payment_gateways\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentGatewaysPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $billing  = $this->settings->get_module_settings( 'billing' );
        $stripe   = $this->settings->get_module_settings( 'stripe' );
        $paypal   = $this->settings->get_module_settings( 'paypal' );
        $paddle   = $this->settings->get_module_settings( 'paddle' );
        $razorpay = $this->settings->get_module_settings( 'razorpay' );
        $mollie   = $this->settings->get_module_settings( 'mollie' );
        $manual   = $this->settings->get_module_settings( 'manual' );
        $adyen    = $this->settings->get_module_settings( 'adyen' );
        $alipay   = $this->settings->get_module_settings( 'alipay' );
        $square   = $this->settings->get_module_settings( 'square' );
        $rows     = $this->gateway_rows( $billing, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual, $adyen, $alipay, $square );
        $methods  = $this->payment_method_rows( $billing, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual, $adyen, $alipay, $square );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-payment-gateways',
            'page_slug' => 'payment-gateways',
            'class'     => 'subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Payment Gateways', 'subscriptionpro' ),
                'subtitle' => __( 'Manage all enabled payment providers, credential sets, hosted checkout readiness, and offline payment instructions from one module-owned workspace.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-credit-card',
                'actions'  => [
                    $this->create_url_button( __( 'Billing Dashboard', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-sack-dollar' ),
                    $this->create_url_button( __( 'Manual Review Queue', 'subscriptionpro' ), $this->get_page_url( 'manual-payments' ), 'secondary', 'fa-solid fa-building-columns' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'overview'  => $this->overview_tab( $billing, $rows, $methods ),
//                        'methods'   => $this->methods_tab( $methods ),
                        'stripe'    => $this->stripe_tab( $billing, $stripe ),
                        'paypal'    => $this->paypal_tab( $billing, $paypal ),
                        'paddle'    => $this->paddle_tab( $billing, $paddle ),
                        'razorpay'  => $this->razorpay_tab( $billing, $razorpay ),
                        'mollie'    => $this->mollie_tab( $billing, $mollie ),
                        'adyen'     => $this->adyen_tab( $billing, $adyen ),
                        'alipay'    => $this->alipay_tab( $billing, $alipay ),
                        'square'    => $this->square_tab( $billing, $square ),
                        'manual'    => $this->manual_tab( $billing, $manual ),
                    ],
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-payment-gateways-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_payment_gateway_settings',
                'nonce'  => $this->create_nonce(),
            ],
        ];
    }

    private function overview_tab( array $billing, array $rows, array $methods ): array {
        return [
            'title' => __( 'Overview', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-table-cells-large',
            'data'  => [
                [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'One Gateway Workspace', 'subscriptionpro' ),
                    'message'    => __( 'This module now owns gateway management. Enable payment methods, maintain credentials, and review readiness here instead of separate provider settings pages.', 'subscriptionpro' ),
                ],
                [
                    'type'    => 'grid',
                    'columns' => 12,
                    'gap'     => '16px',
                    'items'   => [
                        [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Enabled Providers', 'subscriptionpro' ), 'value' => $this->count_enabled( $billing ), 'icon' => 'fa-solid fa-toggle-on', 'class' => 'success' ] ],
                        [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Available Methods', 'subscriptionpro' ), 'value' => $this->count_available_methods( $methods ), 'icon' => 'fa-solid fa-wallet', 'class' => 'info' ] ],
                        [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Hosted Checkout', 'subscriptionpro' ), 'value' => $this->count_hosted( $billing ), 'icon' => 'fa-solid fa-arrow-up-right-from-square', 'class' => 'info' ] ],
                        [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Offline Support', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_manual_enabled'] ) ? __( 'Ready', 'subscriptionpro' ) : __( 'Off', 'subscriptionpro' ), 'icon' => 'fa-solid fa-building-columns', 'class' => ! empty( $billing['billing_gateway_manual_enabled'] ) ? 'success' : 'secondary' ] ],
                    ],
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Provider Availability', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-list-check',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-payment-gateway-overview-table',
                            'columns'    => [
                                'gateway' => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                                'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                'mode'    => [ 'title' => __( 'Mode', 'subscriptionpro' ) ],
                                'notes'   => [ 'title' => __( 'Notes', 'subscriptionpro' ) ],
                            ],
                            'data'       => $rows,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                        ],
                    ],
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'Payment Method Catalog', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-wallet',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-payment-method-catalog-table',
                            'columns'    => [
                                'method'       => [ 'title' => __( 'Method', 'subscriptionpro' ) ],
                                'gateway'      => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                                'availability' => [ 'title' => __( 'Availability', 'subscriptionpro' ) ],
                                'requirements' => [ 'title' => __( 'Requirements', 'subscriptionpro' ) ],
                                'notes'        => [ 'title' => __( 'Notes', 'subscriptionpro' ) ],
                            ],
                            'data'       => $methods,
                            'searchable' => false,
                            'pagination' => [ 'enabled' => false ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function methods_tab( array $methods ): array {
        return [
            'title' => __( 'Methods', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-wallet',
            'data'  => [
                [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'Expanded Payment Method Coverage', 'subscriptionpro' ),
                    'message'    => __( 'This view breaks each gateway into the real payment methods customers can use, including cards, wallets, local banking methods, and offline payment support.', 'subscriptionpro' ),
                ],
                [
                    'type'  => 'card',
                    'title' => __( 'All Supported Methods', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-list',
                    'data'  => [
                        [
                            'type'       => 'data-table',
                            'id'         => 'subscriptionpro-payment-methods-table',
                            'columns'    => [
                                'method'       => [ 'title' => __( 'Method', 'subscriptionpro' ) ],
                                'gateway'      => [ 'title' => __( 'Gateway', 'subscriptionpro' ) ],
                                'availability' => [ 'title' => __( 'Availability', 'subscriptionpro' ) ],
                                'requirements' => [ 'title' => __( 'Requirements', 'subscriptionpro' ) ],
                                'notes'        => [ 'title' => __( 'Notes', 'subscriptionpro' ) ],
                            ],
                            'data'        => $methods,
                            'searchable'  => true,
                            'search_placeholder' => __( 'Search payment methods, gateways, or readiness notes…', 'subscriptionpro' ),
                            'pagination'  => [ 'enabled' => count( $methods ) > 10, 'page_size' => 12 ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function stripe_tab( array $billing, array $stripe ): array {
        return [
            'title' => __( 'Stripe', 'subscriptionpro' ),
            'icon'  => 'fa-brands fa-stripe',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_stripe_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Stripe Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_stripe_enabled'] ) ? __( 'Stripe is enabled for checkout.', 'subscriptionpro' ) : __( 'Stripe is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Stripe Configuration', 'subscriptionpro' ), 'icon' => 'fa-brands fa-stripe', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_stripe_enabled', 'label' => __( 'Enable Stripe', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_stripe_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'stripe_publishable_key', 'label' => __( 'Publishable Key', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_publishable_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'stripe_secret_key', 'label' => __( 'Secret Key', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_secret_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'stripe_webhook_secret', 'label' => __( 'Webhook Secret', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_webhook_secret'] ?? '' ) ],
                    [ 'type' => 'select', 'name' => 'stripe_mode', 'label' => __( 'Mode', 'subscriptionpro' ), 'value' => (string) ( $stripe['stripe_mode'] ?? 'test' ), 'options' => [ [ 'value' => 'test', 'label' => __( 'Test', 'subscriptionpro' ) ], [ 'value' => 'live', 'label' => __( 'Live', 'subscriptionpro' ) ] ] ],
                    [ 'type' => 'toggle', 'name' => 'stripe_tax_enabled', 'label' => __( 'Enable Stripe Tax', 'subscriptionpro' ), 'value' => ! empty( $stripe['stripe_tax_enabled'] ) ],
                    [ 'type' => 'toggle', 'name' => 'stripe_express_checkout_enabled', 'label' => __( 'Enable Express Checkout Wallets', 'subscriptionpro' ), 'value' => ! empty( $stripe['stripe_express_checkout_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'stripe_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/stripe/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_stripe_test_connection' ) ] ],
            ],
        ];
    }

    private function paypal_tab( array $billing, array $paypal ): array {
        return [
            'title' => __( 'PayPal', 'subscriptionpro' ),
            'icon'  => 'fa-brands fa-paypal',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_paypal_enabled'] ) ? 'success' : 'warning', 'title' => __( 'PayPal Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_paypal_enabled'] ) ? __( 'PayPal is enabled for checkout.', 'subscriptionpro' ) : __( 'PayPal is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'PayPal Configuration', 'subscriptionpro' ), 'icon' => 'fa-brands fa-paypal', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_paypal_enabled', 'label' => __( 'Enable PayPal', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_paypal_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'paypal_client_id', 'label' => __( 'Client ID', 'subscriptionpro' ), 'value' => (string) ( $paypal['paypal_client_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'paypal_client_secret', 'label' => __( 'Client Secret', 'subscriptionpro' ), 'value' => (string) ( $paypal['paypal_client_secret'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'paypal_webhook_id', 'label' => __( 'Webhook ID', 'subscriptionpro' ), 'value' => (string) ( $paypal['paypal_webhook_id'] ?? '' ) ],
                    [ 'type' => 'toggle', 'name' => 'paypal_sandbox_mode', 'label' => __( 'Sandbox Mode', 'subscriptionpro' ), 'value' => ! empty( $paypal['paypal_sandbox_mode'] ) ],
                    [ 'type' => 'toggle', 'name' => 'paypal_smart_buttons_enabled', 'label' => __( 'Enable Smart Buttons', 'subscriptionpro' ), 'value' => ! empty( $paypal['paypal_smart_buttons_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'paypal_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/paypal/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_paypal_test_connection', __( 'Test PayPal', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function paddle_tab( array $billing, array $paddle ): array {
        return [
            'title' => __( 'Paddle', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-credit-card',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_paddle_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Paddle Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_paddle_enabled'] ) ? __( 'Paddle is enabled for checkout.', 'subscriptionpro' ) : __( 'Paddle is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Paddle Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-credit-card', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_paddle_enabled', 'label' => __( 'Enable Paddle', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_paddle_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'paddle_seller_id', 'label' => __( 'Seller ID', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_seller_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'paddle_api_key', 'label' => __( 'API Key', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_api_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'paddle_client_token', 'label' => __( 'Client Token', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_client_token'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'paddle_webhook_secret', 'label' => __( 'Webhook Secret', 'subscriptionpro' ), 'value' => (string) ( $paddle['paddle_webhook_secret'] ?? '' ) ],
                    [ 'type' => 'toggle', 'name' => 'paddle_sandbox_mode', 'label' => __( 'Sandbox Mode', 'subscriptionpro' ), 'value' => ! empty( $paddle['paddle_sandbox_mode'] ) ],
                    [ 'type' => 'text', 'name' => 'paddle_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/paddle/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_paddle_test_connection', __( 'Test Paddle', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function razorpay_tab( array $billing, array $razorpay ): array {
        return [
            'title' => __( 'Razorpay', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-bolt',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_razorpay_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Razorpay Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_razorpay_enabled'] ) ? __( 'Razorpay is enabled for checkout.', 'subscriptionpro' ) : __( 'Razorpay is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Razorpay Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-bolt', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_razorpay_enabled', 'label' => __( 'Enable Razorpay', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_razorpay_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'razorpay_key_id', 'label' => __( 'Key ID', 'subscriptionpro' ), 'value' => (string) ( $razorpay['razorpay_key_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'razorpay_key_secret', 'label' => __( 'Key Secret', 'subscriptionpro' ), 'value' => (string) ( $razorpay['razorpay_key_secret'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'razorpay_webhook_secret', 'label' => __( 'Webhook Secret', 'subscriptionpro' ), 'value' => (string) ( $razorpay['razorpay_webhook_secret'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'razorpay_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/razorpay/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_razorpay_test_connection', __( 'Test Razorpay', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function mollie_tab( array $billing, array $mollie ): array {
        return [
            'title' => __( 'Mollie', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-wallet',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_mollie_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Mollie Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_mollie_enabled'] ) ? __( 'Mollie is enabled for checkout.', 'subscriptionpro' ) : __( 'Mollie is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Mollie Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-wallet', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_mollie_enabled', 'label' => __( 'Enable Mollie', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_mollie_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'mollie_api_key', 'label' => __( 'API Key', 'subscriptionpro' ), 'value' => (string) ( $mollie['mollie_api_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'mollie_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/mollie/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_mollie_test_connection', __( 'Test Mollie', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function adyen_tab( array $billing, array $adyen ): array {
        return [
            'title' => __( 'Adyen', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-globe',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_adyen_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Adyen Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_adyen_enabled'] ) ? __( 'Adyen is enabled for checkout.', 'subscriptionpro' ) : __( 'Adyen is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Adyen Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-globe', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_adyen_enabled', 'label' => __( 'Enable Adyen', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_adyen_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'adyen_api_key', 'label' => __( 'API Key', 'subscriptionpro' ), 'value' => (string) ( $adyen['adyen_api_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'adyen_client_key', 'label' => __( 'Client Key', 'subscriptionpro' ), 'value' => (string) ( $adyen['adyen_client_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'adyen_merchant_account', 'label' => __( 'Merchant Account', 'subscriptionpro' ), 'value' => (string) ( $adyen['adyen_merchant_account'] ?? '' ) ],
                    [ 'type' => 'select', 'name' => 'adyen_environment', 'label' => __( 'Environment', 'subscriptionpro' ), 'value' => (string) ( $adyen['adyen_environment'] ?? 'test' ), 'options' => [ [ 'value' => 'test', 'label' => __( 'Test', 'subscriptionpro' ) ], [ 'value' => 'live', 'label' => __( 'Live', 'subscriptionpro' ) ] ] ],
                    [ 'type' => 'text', 'name' => 'adyen_webhook_hmac_key', 'label' => __( 'Webhook HMAC Key', 'subscriptionpro' ), 'value' => (string) ( $adyen['adyen_webhook_hmac_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'adyen_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/adyen/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_adyen_test_connection', __( 'Test Adyen', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function alipay_tab( array $billing, array $alipay ): array {
        return [
            'title' => __( 'Alipay', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-qrcode',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_alipay_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Alipay Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_alipay_enabled'] ) ? __( 'Alipay is enabled for checkout.', 'subscriptionpro' ) : __( 'Alipay is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Alipay Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-qrcode', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_alipay_enabled', 'label' => __( 'Enable Alipay', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_alipay_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'alipay_app_id', 'label' => __( 'App ID', 'subscriptionpro' ), 'value' => (string) ( $alipay['alipay_app_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'alipay_seller_id', 'label' => __( 'Seller ID', 'subscriptionpro' ), 'value' => (string) ( $alipay['alipay_seller_id'] ?? '' ) ],
                    [ 'type' => 'textarea', 'name' => 'alipay_merchant_private_key', 'label' => __( 'Merchant Private Key', 'subscriptionpro' ), 'value' => (string) ( $alipay['alipay_merchant_private_key'] ?? '' ) ],
                    [ 'type' => 'textarea', 'name' => 'alipay_alipay_public_key', 'label' => __( 'Alipay Public Key', 'subscriptionpro' ), 'value' => (string) ( $alipay['alipay_alipay_public_key'] ?? '' ) ],
                    [ 'type' => 'select', 'name' => 'alipay_environment', 'label' => __( 'Environment', 'subscriptionpro' ), 'value' => (string) ( $alipay['alipay_environment'] ?? 'sandbox' ), 'options' => [ [ 'value' => 'sandbox', 'label' => __( 'Sandbox', 'subscriptionpro' ) ], [ 'value' => 'live', 'label' => __( 'Live', 'subscriptionpro' ) ] ] ],
                    [ 'type' => 'text', 'name' => 'alipay_webhook_url_display', 'label' => __( 'Notify URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/alipay/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_alipay_test_connection', __( 'Test Alipay', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function square_tab( array $billing, array $square ): array {
        return [
            'title' => __( 'Square', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-square',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_square_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Square Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_square_enabled'] ) ? __( 'Square is enabled for checkout.', 'subscriptionpro' ) : __( 'Square is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Square Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-square', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_square_enabled', 'label' => __( 'Enable Square', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_square_enabled'] ) ],
                    [ 'type' => 'text', 'name' => 'square_access_token', 'label' => __( 'Access Token', 'subscriptionpro' ), 'value' => (string) ( $square['square_access_token'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'square_application_id', 'label' => __( 'Application ID', 'subscriptionpro' ), 'value' => (string) ( $square['square_application_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'square_location_id', 'label' => __( 'Location ID', 'subscriptionpro' ), 'value' => (string) ( $square['square_location_id'] ?? '' ) ],
                    [ 'type' => 'select', 'name' => 'square_environment', 'label' => __( 'Environment', 'subscriptionpro' ), 'value' => (string) ( $square['square_environment'] ?? 'sandbox' ), 'options' => [ [ 'value' => 'sandbox', 'label' => __( 'Sandbox', 'subscriptionpro' ) ], [ 'value' => 'live', 'label' => __( 'Live', 'subscriptionpro' ) ] ] ],
                    [ 'type' => 'text', 'name' => 'square_webhook_signature_key', 'label' => __( 'Webhook Signature Key', 'subscriptionpro' ), 'value' => (string) ( $square['square_webhook_signature_key'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'square_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/square/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_square_test_connection', __( 'Test Square', 'subscriptionpro' ) ) ] ],
            ],
        ];
    }

    private function manual_tab( array $billing, array $manual ): array {
        return [
            'title' => __( 'Manual', 'subscriptionpro' ),
            'icon'  => 'fa-solid fa-building-columns',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_manual_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Manual Payment Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_manual_enabled'] ) ? __( 'Offline and bank transfer flows are enabled.', 'subscriptionpro' ) : __( 'Manual payment is currently disabled.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Manual Payment Configuration', 'subscriptionpro' ), 'icon' => 'fa-solid fa-building-columns', 'data' => [
                    [ 'type' => 'toggle', 'name' => 'billing_gateway_manual_enabled', 'label' => __( 'Enable Manual / Offline Payment', 'subscriptionpro' ), 'value' => ! empty( $billing['billing_gateway_manual_enabled'] ) ],
                    [ 'type' => 'textarea', 'name' => 'manual_payment_instructions_html', 'label' => __( 'Payment Instructions', 'subscriptionpro' ), 'value' => (string) ( $manual['manual_payment_instructions_html'] ?? '' ), 'description' => __( 'Shown to customers when they select manual payment during checkout.', 'subscriptionpro' ) ],
                    [ 'type' => 'text', 'name' => 'manual_payment_confirmation_template_key', 'label' => __( 'Confirmation Template Key', 'subscriptionpro' ), 'value' => (string) ( $manual['manual_payment_confirmation_template_key'] ?? 'manual_payment_pending' ) ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => [
                    $this->create_ajax_button( __( 'Save Manual Gateway', 'subscriptionpro' ), 'subscriptionpro_save_payment_gateway_settings', [], 'primary', 'fa-solid fa-floppy-disk' ),
                    $this->create_url_button( __( 'Open Manual Review Queue', 'subscriptionpro' ), $this->get_page_url( 'manual-payments' ), 'secondary', 'fa-solid fa-list-check' ),
                ] ] ],
            ],
        ];
    }

    private function gateway_footer_buttons( string $test_action, ?string $test_label = null ): array {
        return [
            $this->create_ajax_button( __( 'Save Gateway', 'subscriptionpro' ), 'subscriptionpro_save_payment_gateway_settings', [], 'primary', 'fa-solid fa-floppy-disk' ),
            $this->create_ajax_button( $test_label ?: __( 'Test Connection', 'subscriptionpro' ), $test_action, [], 'secondary', 'fa-solid fa-plug' ),
        ];
    }

    private function count_enabled( array $billing ): int {
        $count = 0;
        foreach ( [ 'billing_gateway_stripe_enabled', 'billing_gateway_paypal_enabled', 'billing_gateway_paddle_enabled', 'billing_gateway_razorpay_enabled', 'billing_gateway_mollie_enabled', 'billing_gateway_adyen_enabled', 'billing_gateway_alipay_enabled', 'billing_gateway_square_enabled', 'billing_gateway_manual_enabled' ] as $key ) {
            if ( ! empty( $billing[ $key ] ) ) {
                ++$count;
            }
        }
        return $count;
    }

    private function count_hosted( array $billing ): int {
        $count = 0;
        foreach ( [ 'billing_gateway_stripe_enabled', 'billing_gateway_paypal_enabled', 'billing_gateway_paddle_enabled', 'billing_gateway_razorpay_enabled', 'billing_gateway_mollie_enabled', 'billing_gateway_adyen_enabled', 'billing_gateway_alipay_enabled', 'billing_gateway_square_enabled' ] as $key ) {
            if ( ! empty( $billing[ $key ] ) ) {
                ++$count;
            }
        }
        return $count;
    }

    private function count_available_methods( array $methods ): int {
        $count = 0;

        foreach ( $methods as $method ) {
            if ( ! empty( $method['availability']['content'] ) && __( 'Available', 'subscriptionpro' ) === $method['availability']['content'] ) {
                ++$count;
            }
        }

        return $count;
    }

    private function gateway_rows( array $billing, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual, array $adyen, array $alipay, array $square ): array {
        return [
            $this->row( __( 'Stripe', 'subscriptionpro' ), ! empty( $billing['billing_gateway_stripe_enabled'] ), ucfirst( (string) ( $stripe['stripe_mode'] ?? 'test' ) ), ! empty( $stripe['stripe_publishable_key'] ) && ! empty( $stripe['stripe_secret_key'] ) ? __( 'Hosted checkout ready.', 'subscriptionpro' ) : __( 'Missing keys.', 'subscriptionpro' ) ),
            $this->row( __( 'PayPal', 'subscriptionpro' ), ! empty( $billing['billing_gateway_paypal_enabled'] ), ! empty( $paypal['paypal_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Live', 'subscriptionpro' ), ! empty( $paypal['paypal_client_id'] ) && ! empty( $paypal['paypal_client_secret'] ) ? __( 'Buttons ready.', 'subscriptionpro' ) : __( 'Missing credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Paddle', 'subscriptionpro' ), ! empty( $billing['billing_gateway_paddle_enabled'] ), ! empty( $paddle['paddle_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Production', 'subscriptionpro' ), ! empty( $paddle['paddle_api_key'] ) && ! empty( $paddle['paddle_client_token'] ) ? __( 'Overlay ready.', 'subscriptionpro' ) : __( 'Missing API/client token.', 'subscriptionpro' ) ),
            $this->row( __( 'Razorpay', 'subscriptionpro' ), ! empty( $billing['billing_gateway_razorpay_enabled'] ), __( 'By key', 'subscriptionpro' ), ! empty( $razorpay['razorpay_key_id'] ) && ! empty( $razorpay['razorpay_key_secret'] ) ? __( 'Checkout ready.', 'subscriptionpro' ) : __( 'Missing keys.', 'subscriptionpro' ) ),
            $this->row( __( 'Mollie', 'subscriptionpro' ), ! empty( $billing['billing_gateway_mollie_enabled'] ), ! empty( $mollie['mollie_api_key'] ) && str_starts_with( (string) $mollie['mollie_api_key'], 'live_' ) ? __( 'Live', 'subscriptionpro' ) : __( 'Test', 'subscriptionpro' ), ! empty( $mollie['mollie_api_key'] ) ? __( 'API key detected.', 'subscriptionpro' ) : __( 'Missing API key.', 'subscriptionpro' ) ),
            $this->row( __( 'Adyen', 'subscriptionpro' ), ! empty( $billing['billing_gateway_adyen_enabled'] ), ucfirst( (string) ( $adyen['adyen_environment'] ?? 'test' ) ), ! empty( $adyen['adyen_api_key'] ) && ! empty( $adyen['adyen_client_key'] ) && ! empty( $adyen['adyen_merchant_account'] ) ? __( 'Checkout ready.', 'subscriptionpro' ) : __( 'Missing Adyen credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Alipay', 'subscriptionpro' ), ! empty( $billing['billing_gateway_alipay_enabled'] ), ucfirst( (string) ( $alipay['alipay_environment'] ?? 'sandbox' ) ), ! empty( $alipay['alipay_app_id'] ) && ! empty( $alipay['alipay_seller_id'] ) && ! empty( $alipay['alipay_merchant_private_key'] ) && ! empty( $alipay['alipay_alipay_public_key'] ) ? __( 'Wallet checkout ready.', 'subscriptionpro' ) : __( 'Missing Alipay credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Square', 'subscriptionpro' ), ! empty( $billing['billing_gateway_square_enabled'] ), ucfirst( (string) ( $square['square_environment'] ?? 'sandbox' ) ), ! empty( $square['square_access_token'] ) && ! empty( $square['square_application_id'] ) && ! empty( $square['square_location_id'] ) ? __( 'Checkout ready.', 'subscriptionpro' ) : __( 'Missing Square credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Manual / Offline', 'subscriptionpro' ), ! empty( $billing['billing_gateway_manual_enabled'] ), __( 'Offline', 'subscriptionpro' ), ! empty( $manual['manual_payment_instructions_html'] ) ? __( 'Instructions configured.', 'subscriptionpro' ) : __( 'Add instructions.', 'subscriptionpro' ) ),
        ];
    }

    private function payment_method_rows( array $billing, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual, array $adyen, array $alipay, array $square ): array {
        $stripe_ready   = ! empty( $billing['billing_gateway_stripe_enabled'] ) && ! empty( $stripe['stripe_publishable_key'] ) && ! empty( $stripe['stripe_secret_key'] );
        $paypal_ready   = ! empty( $billing['billing_gateway_paypal_enabled'] ) && ! empty( $paypal['paypal_client_id'] ) && ! empty( $paypal['paypal_client_secret'] );
        $paddle_ready   = ! empty( $billing['billing_gateway_paddle_enabled'] ) && ! empty( $paddle['paddle_api_key'] ) && ! empty( $paddle['paddle_client_token'] );
        $razorpay_ready = ! empty( $billing['billing_gateway_razorpay_enabled'] ) && ! empty( $razorpay['razorpay_key_id'] ) && ! empty( $razorpay['razorpay_key_secret'] );
        $mollie_ready   = ! empty( $billing['billing_gateway_mollie_enabled'] ) && ! empty( $mollie['mollie_api_key'] );
        $adyen_ready    = ! empty( $billing['billing_gateway_adyen_enabled'] ) && ! empty( $adyen['adyen_api_key'] ) && ! empty( $adyen['adyen_client_key'] ) && ! empty( $adyen['adyen_merchant_account'] );
        $alipay_ready   = ! empty( $billing['billing_gateway_alipay_enabled'] ) && ! empty( $alipay['alipay_app_id'] ) && ! empty( $alipay['alipay_seller_id'] ) && ! empty( $alipay['alipay_merchant_private_key'] ) && ! empty( $alipay['alipay_alipay_public_key'] );
        $square_ready   = ! empty( $billing['billing_gateway_square_enabled'] ) && ! empty( $square['square_access_token'] ) && ! empty( $square['square_application_id'] ) && ! empty( $square['square_location_id'] );
        $manual_ready   = ! empty( $billing['billing_gateway_manual_enabled'] ) && ! empty( $manual['manual_payment_instructions_html'] );
        $wallets_ready  = $stripe_ready && ! empty( $stripe['stripe_express_checkout_enabled'] );

        return [
            $this->payment_method_row( __( 'Credit / Debit Cards', 'subscriptionpro' ), __( 'Stripe', 'subscriptionpro' ), $stripe_ready, __( 'Stripe keys', 'subscriptionpro' ), __( 'Standard hosted checkout by card.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Apple Pay', 'subscriptionpro' ), __( 'Stripe', 'subscriptionpro' ), $wallets_ready, __( 'Stripe Express Checkout', 'subscriptionpro' ), __( 'Available on supported Apple devices and browsers.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Google Pay', 'subscriptionpro' ), __( 'Stripe', 'subscriptionpro' ), $wallets_ready, __( 'Stripe Express Checkout', 'subscriptionpro' ), __( 'Available on supported browsers and Android devices.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Link', 'subscriptionpro' ), __( 'Stripe', 'subscriptionpro' ), $wallets_ready, __( 'Stripe Express Checkout', 'subscriptionpro' ), __( 'Accelerated repeat checkout via Stripe Link.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'PayPal Wallet', 'subscriptionpro' ), __( 'PayPal', 'subscriptionpro' ), $paypal_ready, __( 'PayPal credentials', 'subscriptionpro' ), __( 'Native PayPal subscription checkout.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Pay Later', 'subscriptionpro' ), __( 'PayPal', 'subscriptionpro' ), $paypal_ready && ! empty( $paypal['paypal_smart_buttons_enabled'] ), __( 'PayPal Smart Buttons', 'subscriptionpro' ), __( 'Displayed when eligible in the customer region.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Cards', 'subscriptionpro' ), __( 'Paddle', 'subscriptionpro' ), $paddle_ready, __( 'Paddle API + client token', 'subscriptionpro' ), __( 'Cards via Paddle hosted overlay.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Local Payment Methods', 'subscriptionpro' ), __( 'Paddle', 'subscriptionpro' ), $paddle_ready, __( 'Paddle hosted checkout', 'subscriptionpro' ), __( 'Local methods depend on customer location and Paddle support.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Cards', 'subscriptionpro' ), __( 'Razorpay', 'subscriptionpro' ), $razorpay_ready, __( 'Razorpay keys', 'subscriptionpro' ), __( 'Cards supported through Razorpay Checkout.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'UPI', 'subscriptionpro' ), __( 'Razorpay', 'subscriptionpro' ), $razorpay_ready, __( 'Razorpay keys', 'subscriptionpro' ), __( 'UPI apps and intent-based flows where supported.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Netbanking', 'subscriptionpro' ), __( 'Razorpay', 'subscriptionpro' ), $razorpay_ready, __( 'Razorpay keys', 'subscriptionpro' ), __( 'Popular for Indian market checkout flows.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Cards', 'subscriptionpro' ), __( 'Mollie', 'subscriptionpro' ), $mollie_ready, __( 'Mollie API key', 'subscriptionpro' ), __( 'Card payments through Mollie.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'iDEAL', 'subscriptionpro' ), __( 'Mollie', 'subscriptionpro' ), $mollie_ready, __( 'Mollie API key', 'subscriptionpro' ), __( 'Common Dutch bank redirect payment method.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Bancontact', 'subscriptionpro' ), __( 'Mollie', 'subscriptionpro' ), $mollie_ready, __( 'Mollie API key', 'subscriptionpro' ), __( 'Popular Belgian payment method.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'SEPA Direct Debit', 'subscriptionpro' ), __( 'Mollie', 'subscriptionpro' ), $mollie_ready, __( 'Mollie API key', 'subscriptionpro' ), __( 'Useful for recurring euro billing flows.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Sofort / Klarna Bank Transfer', 'subscriptionpro' ), __( 'Mollie', 'subscriptionpro' ), $mollie_ready, __( 'Mollie API key', 'subscriptionpro' ), __( 'Shown where the local method is supported.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Cards', 'subscriptionpro' ), __( 'Adyen', 'subscriptionpro' ), $adyen_ready, __( 'Adyen API key, client key, merchant account', 'subscriptionpro' ), __( 'Adyen card checkout for international payment coverage.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Wallets / Local Methods', 'subscriptionpro' ), __( 'Adyen', 'subscriptionpro' ), $adyen_ready, __( 'Adyen checkout configuration', 'subscriptionpro' ), __( 'Apple Pay, Google Pay, and local methods depend on Adyen account setup.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Alipay Wallet', 'subscriptionpro' ), __( 'Alipay', 'subscriptionpro' ), $alipay_ready, __( 'Alipay app, seller, and key pair', 'subscriptionpro' ), __( 'Direct Alipay wallet-based checkout for supported markets.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'QR / Redirect Checkout', 'subscriptionpro' ), __( 'Alipay', 'subscriptionpro' ), $alipay_ready, __( 'Alipay live or sandbox app setup', 'subscriptionpro' ), __( 'Customer completes payment by QR or redirect depending on integration mode.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Cards', 'subscriptionpro' ), __( 'Square', 'subscriptionpro' ), $square_ready, __( 'Square access token, application ID, location ID', 'subscriptionpro' ), __( 'Square hosted checkout for standard card payments.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Digital Wallets', 'subscriptionpro' ), __( 'Square', 'subscriptionpro' ), $square_ready, __( 'Square checkout availability by region/device', 'subscriptionpro' ), __( 'Apple Pay and Google Pay may appear when Square checkout supports them.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Bank Transfer', 'subscriptionpro' ), __( 'Manual / Offline', 'subscriptionpro' ), $manual_ready, __( 'Manual payment instructions', 'subscriptionpro' ), __( 'Customer submits proof/reference and waits for admin approval.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Offline Invoice Payment', 'subscriptionpro' ), __( 'Manual / Offline', 'subscriptionpro' ), $manual_ready, __( 'Manual payment instructions', 'subscriptionpro' ), __( 'Useful for B2B or negotiated offline billing.', 'subscriptionpro' ) ),
        ];
    }

    private function row( string $gateway, bool $enabled, string $mode, string $notes ): array {
        return [
            'gateway' => esc_html( $gateway ),
            'status'  => [ 'content' => esc_html( $enabled ? __( 'Enabled', 'subscriptionpro' ) : __( 'Disabled', 'subscriptionpro' ) ), 'class' => $enabled ? 'success' : 'secondary' ],
            'mode'    => esc_html( $mode ),
            'notes'   => esc_html( $notes ),
        ];
    }

    private function payment_method_row( string $method, string $gateway, bool $available, string $requirements, string $notes ): array {
        return [
            'method'       => esc_html( $method ),
            'gateway'      => esc_html( $gateway ),
            'availability' => [
                'content' => esc_html( $available ? __( 'Available', 'subscriptionpro' ) : __( 'Not Ready', 'subscriptionpro' ) ),
                'class'   => $available ? 'success' : 'warning',
            ],
            'requirements' => esc_html( $requirements ),
            'notes'        => esc_html( $notes ),
        ];
    }
}
