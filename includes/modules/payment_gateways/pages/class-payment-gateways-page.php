<?php
/**
 * Unified payment gateways page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\payment_gateways\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\payment_gateways\PaymentGatewaysModule;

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
        $amazon_pay = $this->settings->get_module_settings( 'amazon_pay' );
        $square   = $this->settings->get_module_settings( 'square' );
        $rows     = $this->gateway_rows( $billing, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual, $adyen, $alipay, $amazon_pay, $square );
        $methods  = $this->payment_method_rows( $billing, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual, $adyen, $alipay, $amazon_pay, $square );

        $tabs = $this->build_gateway_tabs( $billing, $stripe, $paypal, $paddle, $razorpay, $mollie, $manual, $adyen, $alipay, $amazon_pay, $square, $rows, $methods );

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
                    'tabs' => $tabs,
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
                    'type'  => 'card',
                    'title' => __( 'Gateway Activation', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-toggle-on',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => $this->gateway_activation_cards( $billing ),
                        ],
                    ],
                    'footer' => [
                        'type'      => 'button-group',
                        'alignment' => 'left',
                        'buttons'   => [
                            $this->create_ajax_button( __( 'Save Gateway Activation', 'subscriptionpro' ), 'subscriptionpro_save_payment_gateway_settings', [], 'primary', 'fa-solid fa-floppy-disk' ),
                        ],
                    ],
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

    private function gateway_activation_cards( array $billing ): array {
        $definitions = [
            'gateway_stripe' => [ 'label' => __( 'Stripe', 'subscriptionpro' ), 'icon' => 'fa-brands fa-stripe', 'description' => __( 'Cards, wallets, subscriptions, and hosted checkout.', 'subscriptionpro' ) ],
            'gateway_paypal' => [ 'label' => __( 'PayPal', 'subscriptionpro' ), 'icon' => 'fa-brands fa-paypal', 'description' => __( 'PayPal wallet, smart buttons, and pay later.', 'subscriptionpro' ) ],
            'gateway_paddle' => [ 'label' => __( 'Paddle', 'subscriptionpro' ), 'icon' => 'fa-solid fa-credit-card', 'description' => __( 'Hosted billing for SaaS subscriptions and tax-aware checkout.', 'subscriptionpro' ) ],
            'gateway_razorpay' => [ 'label' => __( 'Razorpay', 'subscriptionpro' ), 'icon' => 'fa-solid fa-bolt', 'description' => __( 'Cards, UPI, and netbanking for Indian checkout flows.', 'subscriptionpro' ) ],
            'gateway_mollie' => [ 'label' => __( 'Mollie', 'subscriptionpro' ), 'icon' => 'fa-solid fa-wallet', 'description' => __( 'European local methods including iDEAL and SEPA.', 'subscriptionpro' ) ],
            'gateway_adyen' => [ 'label' => __( 'Adyen', 'subscriptionpro' ), 'icon' => 'fa-solid fa-globe', 'description' => __( 'Global enterprise checkout with cards and local methods.', 'subscriptionpro' ) ],
            'gateway_alipay' => [ 'label' => __( 'Alipay', 'subscriptionpro' ), 'icon' => 'fa-solid fa-qrcode', 'description' => __( 'Wallet and QR/redirect payments for supported markets.', 'subscriptionpro' ) ],
            'gateway_amazon_pay' => [ 'label' => __( 'Amazon Pay', 'subscriptionpro' ), 'icon' => 'fa-brands fa-amazon-pay', 'description' => __( 'Amazon account wallet checkout with recurring permissions.', 'subscriptionpro' ) ],
            'gateway_square' => [ 'label' => __( 'Square', 'subscriptionpro' ), 'icon' => 'fa-solid fa-square', 'description' => __( 'Hosted card checkout and wallet support through Square.', 'subscriptionpro' ) ],
            'gateway_manual' => [ 'label' => __( 'Manual / Offline', 'subscriptionpro' ), 'icon' => 'fa-solid fa-building-columns', 'description' => __( 'Bank transfer, invoice payment, and manual approval flows.', 'subscriptionpro' ) ],
        ];

        $items = [];
        $module = $this->payment_gateways_module();

        foreach ( $definitions as $provider_id => $definition ) {
            $toggle_key = $module->get_provider_definitions()[ $provider_id ]['toggle_key'] ?? '';
            $locked     = ! $module->is_provider_allowed( $provider_id );
            $enabled    = ! $locked && ! empty( $billing[ $toggle_key ] );
            $status     = $locked ? __( 'Pro', 'subscriptionpro' ) : ( $enabled ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ) );
            $description = $definition['description'];

            if ( $locked ) {
                $description .= ' ' . __( 'Upgrade to Pro to enable this gateway.', 'subscriptionpro' );
            }

            $items[] = [
                'span'      => 4,
                'component' => [
                    'type'  => 'card',
                    'class' => 'subscriptionpro-gateway-activation-card' . ( $enabled ? ' is-active' : ' is-inactive' ) . ( $locked ? ' is-locked' : '' ),
                    'icon'  => $definition['icon'],
                    'title' => $definition['label'],
                    'data'  => [
                        [
                            'type'    => 'html',
                            'content' => '<div class="subscriptionpro-gateway-activation-card__meta"><span class="subscriptionpro-gateway-activation-card__status" data-gateway-status>' . esc_html( $status ) . '</span></div><p class="subscriptionpro-gateway-activation-card__description">' . esc_html( $description ) . '</p>',
                        ],
                        [
                            'type'          => 'toggle',
                            'name'          => $toggle_key,
                            'label'         => __( 'Active', 'subscriptionpro' ),
                            'value'         => $enabled,
                            'disabled'      => $locked,
                            'wrapper_class' => 'subscriptionpro-gateway-activation-card__control',
                        ],
                    ],
                ],
            ];
        }

        return $items;
    }

    private function build_gateway_tabs( array $billing, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual, array $adyen, array $alipay, array $amazon_pay, array $square, array $rows, array $methods ): array {
        $tabs = [
            'overview' => $this->overview_tab( $billing, $rows, $methods ),
        ];

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_stripe' ) ) {
            $tabs['stripe'] = $this->stripe_tab( $billing, $stripe );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_paypal' ) ) {
            $tabs['paypal'] = $this->paypal_tab( $billing, $paypal );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_paddle' ) ) {
            $tabs['paddle'] = $this->paddle_tab( $billing, $paddle );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_razorpay' ) ) {
            $tabs['razorpay'] = $this->razorpay_tab( $billing, $razorpay );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_mollie' ) ) {
            $tabs['mollie'] = $this->mollie_tab( $billing, $mollie );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_adyen' ) ) {
            $tabs['adyen'] = $this->adyen_tab( $billing, $adyen );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_alipay' ) ) {
            $tabs['alipay'] = $this->alipay_tab( $billing, $alipay );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_amazon_pay' ) ) {
            $tabs['amazon_pay'] = $this->amazon_pay_tab( $billing, $amazon_pay );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_square' ) ) {
            $tabs['square'] = $this->square_tab( $billing, $square );
        }

        if ( $this->is_gateway_tab_enabled( $billing, 'gateway_manual' ) ) {
            $tabs['manual'] = $this->manual_tab( $billing, $manual );
        }

        return $tabs;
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

    private function amazon_pay_tab( array $billing, array $amazon_pay ): array {
        return [
            'title' => __( 'Amazon', 'subscriptionpro' ),
            'icon'  => 'fa-brands fa-amazon-pay',
            'data'  => [
                [ 'type' => 'alert-box', 'alert_type' => ! empty( $billing['billing_gateway_amazon_pay_enabled'] ) ? 'success' : 'warning', 'title' => __( 'Amazon Pay Availability', 'subscriptionpro' ), 'message' => ! empty( $billing['billing_gateway_amazon_pay_enabled'] ) ? __( 'Amazon Pay is enabled for checkout.', 'subscriptionpro' ) : __( 'Amazon Pay is currently disabled for checkout.', 'subscriptionpro' ) ],
                [ 'type' => 'card', 'title' => __( 'Amazon Pay Configuration', 'subscriptionpro' ), 'icon' => 'fa-brands fa-amazon-pay', 'data' => [
                    [ 'type' => 'text', 'name' => 'amazon_pay_merchant_id', 'label' => __( 'Merchant ID', 'subscriptionpro' ), 'value' => (string) ( $amazon_pay['amazon_pay_merchant_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'amazon_pay_store_id', 'label' => __( 'Store ID', 'subscriptionpro' ), 'value' => (string) ( $amazon_pay['amazon_pay_store_id'] ?? '' ) ],
                    [ 'type' => 'text', 'name' => 'amazon_pay_public_key_id', 'label' => __( 'Public Key ID', 'subscriptionpro' ), 'value' => (string) ( $amazon_pay['amazon_pay_public_key_id'] ?? '' ) ],
                    [ 'type' => 'textarea', 'name' => 'amazon_pay_private_key', 'label' => __( 'Private Key', 'subscriptionpro' ), 'value' => (string) ( $amazon_pay['amazon_pay_private_key'] ?? '' ) ],
                    [ 'type' => 'select', 'name' => 'amazon_pay_region', 'label' => __( 'Region', 'subscriptionpro' ), 'value' => (string) ( $amazon_pay['amazon_pay_region'] ?? 'us' ), 'options' => [ [ 'value' => 'us', 'label' => __( 'US', 'subscriptionpro' ) ], [ 'value' => 'eu', 'label' => __( 'EU', 'subscriptionpro' ) ], [ 'value' => 'jp', 'label' => __( 'Japan', 'subscriptionpro' ) ] ] ],
                    [ 'type' => 'toggle', 'name' => 'amazon_pay_sandbox_mode', 'label' => __( 'Sandbox Mode', 'subscriptionpro' ), 'value' => ! empty( $amazon_pay['amazon_pay_sandbox_mode'] ) ],
                    [ 'type' => 'text', 'name' => 'amazon_pay_webhook_url_display', 'label' => __( 'Webhook URL', 'subscriptionpro' ), 'value' => home_url( '/subscriptionpro/webhook/amazon_pay/' ), 'readonly' => true ],
                ], 'footer' => [ 'type' => 'button-group', 'alignment' => 'left', 'buttons' => $this->gateway_footer_buttons( 'subscriptionpro_amazon_pay_test_connection', __( 'Test Amazon Pay', 'subscriptionpro' ) ) ] ],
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
        foreach ( $this->payment_gateways_module()->get_provider_definitions() as $provider_id => $definition ) {
            $key = $definition['toggle_key'];
            if ( ! empty( $billing[ $key ] ) && $this->payment_gateways_module()->is_provider_allowed( $provider_id ) ) {
                ++$count;
            }
        }
        return $count;
    }

    private function count_hosted( array $billing ): int {
        $count = 0;
        foreach ( [ 'gateway_stripe', 'gateway_paypal', 'gateway_paddle', 'gateway_razorpay', 'gateway_mollie', 'gateway_adyen', 'gateway_alipay', 'gateway_amazon_pay', 'gateway_square' ] as $provider_id ) {
            $key = $this->payment_gateways_module()->get_provider_definitions()[ $provider_id ]['toggle_key'];
            if ( ! empty( $billing[ $key ] ) && $this->payment_gateways_module()->is_provider_allowed( $provider_id ) ) {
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

    private function gateway_rows( array $billing, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual, array $adyen, array $alipay, array $amazon_pay, array $square ): array {
        return [
            $this->row( __( 'Stripe', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_stripe' ), ucfirst( (string) ( $stripe['stripe_mode'] ?? 'test' ) ), ! empty( $stripe['stripe_publishable_key'] ) && ! empty( $stripe['stripe_secret_key'] ) ? __( 'Hosted checkout ready.', 'subscriptionpro' ) : __( 'Missing keys.', 'subscriptionpro' ) ),
            $this->row( __( 'PayPal', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_paypal' ), ! empty( $paypal['paypal_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Live', 'subscriptionpro' ), ! empty( $paypal['paypal_client_id'] ) && ! empty( $paypal['paypal_client_secret'] ) ? __( 'Buttons ready.', 'subscriptionpro' ) : __( 'Missing credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Paddle', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_paddle' ), ! empty( $paddle['paddle_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Production', 'subscriptionpro' ), ! empty( $paddle['paddle_api_key'] ) && ! empty( $paddle['paddle_client_token'] ) ? __( 'Overlay ready.', 'subscriptionpro' ) : __( 'Missing API/client token.', 'subscriptionpro' ) ),
            $this->row( __( 'Razorpay', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_razorpay' ), __( 'By key', 'subscriptionpro' ), ! empty( $razorpay['razorpay_key_id'] ) && ! empty( $razorpay['razorpay_key_secret'] ) ? __( 'Checkout ready.', 'subscriptionpro' ) : __( 'Missing keys.', 'subscriptionpro' ) ),
            $this->row( __( 'Mollie', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_mollie' ), ! empty( $mollie['mollie_api_key'] ) && str_starts_with( (string) $mollie['mollie_api_key'], 'live_' ) ? __( 'Live', 'subscriptionpro' ) : __( 'Test', 'subscriptionpro' ), ! empty( $mollie['mollie_api_key'] ) ? __( 'API key detected.', 'subscriptionpro' ) : __( 'Missing API key.', 'subscriptionpro' ) ),
            $this->row( __( 'Adyen', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_adyen' ), ucfirst( (string) ( $adyen['adyen_environment'] ?? 'test' ) ), ! empty( $adyen['adyen_api_key'] ) && ! empty( $adyen['adyen_client_key'] ) && ! empty( $adyen['adyen_merchant_account'] ) ? __( 'Checkout ready.', 'subscriptionpro' ) : __( 'Missing Adyen credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Alipay', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_alipay' ), ucfirst( (string) ( $alipay['alipay_environment'] ?? 'sandbox' ) ), ! empty( $alipay['alipay_app_id'] ) && ! empty( $alipay['alipay_seller_id'] ) && ! empty( $alipay['alipay_merchant_private_key'] ) && ! empty( $alipay['alipay_alipay_public_key'] ) ? __( 'Wallet checkout ready.', 'subscriptionpro' ) : __( 'Missing Alipay credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Amazon Pay', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_amazon_pay' ), ! empty( $amazon_pay['amazon_pay_sandbox_mode'] ) ? __( 'Sandbox', 'subscriptionpro' ) : __( 'Live', 'subscriptionpro' ), ! empty( $amazon_pay['amazon_pay_merchant_id'] ) && ! empty( $amazon_pay['amazon_pay_store_id'] ) && ! empty( $amazon_pay['amazon_pay_public_key_id'] ) && ! empty( $amazon_pay['amazon_pay_private_key'] ) ? __( 'Wallet checkout ready.', 'subscriptionpro' ) : __( 'Missing Amazon Pay credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Square', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_square' ), ucfirst( (string) ( $square['square_environment'] ?? 'sandbox' ) ), ! empty( $square['square_access_token'] ) && ! empty( $square['square_application_id'] ) && ! empty( $square['square_location_id'] ) ? __( 'Checkout ready.', 'subscriptionpro' ) : __( 'Missing Square credentials.', 'subscriptionpro' ) ),
            $this->row( __( 'Manual / Offline', 'subscriptionpro' ), $this->is_gateway_tab_enabled( $billing, 'gateway_manual' ), __( 'Offline', 'subscriptionpro' ), ! empty( $manual['manual_payment_instructions_html'] ) ? __( 'Instructions configured.', 'subscriptionpro' ) : __( 'Add instructions.', 'subscriptionpro' ) ),
        ];
    }

    private function payment_method_rows( array $billing, array $stripe, array $paypal, array $paddle, array $razorpay, array $mollie, array $manual, array $adyen, array $alipay, array $amazon_pay, array $square ): array {
        $stripe_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_stripe' ) && ! empty( $stripe['stripe_publishable_key'] ) && ! empty( $stripe['stripe_secret_key'] );
        $paypal_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_paypal' ) && ! empty( $paypal['paypal_client_id'] ) && ! empty( $paypal['paypal_client_secret'] );
        $paddle_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_paddle' ) && ! empty( $paddle['paddle_api_key'] ) && ! empty( $paddle['paddle_client_token'] );
        $razorpay_ready = $this->is_gateway_tab_enabled( $billing, 'gateway_razorpay' ) && ! empty( $razorpay['razorpay_key_id'] ) && ! empty( $razorpay['razorpay_key_secret'] );
        $mollie_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_mollie' ) && ! empty( $mollie['mollie_api_key'] );
        $adyen_ready    = $this->is_gateway_tab_enabled( $billing, 'gateway_adyen' ) && ! empty( $adyen['adyen_api_key'] ) && ! empty( $adyen['adyen_client_key'] ) && ! empty( $adyen['adyen_merchant_account'] );
        $alipay_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_alipay' ) && ! empty( $alipay['alipay_app_id'] ) && ! empty( $alipay['alipay_seller_id'] ) && ! empty( $alipay['alipay_merchant_private_key'] ) && ! empty( $alipay['alipay_alipay_public_key'] );
        $amazon_pay_ready = $this->is_gateway_tab_enabled( $billing, 'gateway_amazon_pay' ) && ! empty( $amazon_pay['amazon_pay_merchant_id'] ) && ! empty( $amazon_pay['amazon_pay_store_id'] ) && ! empty( $amazon_pay['amazon_pay_public_key_id'] ) && ! empty( $amazon_pay['amazon_pay_private_key'] );
        $square_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_square' ) && ! empty( $square['square_access_token'] ) && ! empty( $square['square_application_id'] ) && ! empty( $square['square_location_id'] );
        $manual_ready   = $this->is_gateway_tab_enabled( $billing, 'gateway_manual' ) && ! empty( $manual['manual_payment_instructions_html'] );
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
            $this->payment_method_row( __( 'Amazon Wallet Checkout', 'subscriptionpro' ), __( 'Amazon Pay', 'subscriptionpro' ), $amazon_pay_ready, __( 'Amazon merchant, store, key pair', 'subscriptionpro' ), __( 'Amazon account wallet checkout with hosted review and return flow.', 'subscriptionpro' ) ),
            $this->payment_method_row( __( 'Recurring Wallet Billing', 'subscriptionpro' ), __( 'Amazon Pay', 'subscriptionpro' ), $amazon_pay_ready, __( 'Amazon Pay recurring checkout support', 'subscriptionpro' ), __( 'Recurring subscription approval handled through Amazon Pay charge permissions.', 'subscriptionpro' ) ),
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

    private function is_gateway_tab_enabled( array $billing, string $provider_id ): bool {
        $module = $this->payment_gateways_module();
        $toggle_key = $module->get_provider_definitions()[ $provider_id ]['toggle_key'] ?? '';

        return '' !== $toggle_key && ! empty( $billing[ $toggle_key ] ) && $module->is_provider_allowed( $provider_id );
    }

    private function payment_gateways_module(): PaymentGatewaysModule {
        $module = $this->plugin->modules->get( 'payment_gateways' );

        if ( ! $module instanceof PaymentGatewaysModule ) {
            throw new \RuntimeException( 'Payment gateways module is not available.' );
        }

        return $module;
    }
}
