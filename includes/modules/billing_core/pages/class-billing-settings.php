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
        $settings = $this->settings->get_module_settings( 'billing' );

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-billing-settings',
            'page_slug' => 'billing-settings',
            'class'     => 'subscriptionpro-billing-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Billing Settings', 'subscriptionpro' ),
                'subtitle' => __( 'Configure gateways, invoicing defaults, and dunning behavior through the shared framework settings layer.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-sliders',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                ],
            ],
            'data'      => [
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'gateways' => [
                            'title' => __( 'Gateways', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-link',
                            'data'  => [
                                [
                                    'type'       => 'alert-box',
                                    'alert_type' => 'info',
                                    'title'      => __( 'Gateway Enablement', 'subscriptionpro' ),
                                    'message'    => __( 'Enable only the gateways you plan to configure. Each gateway module can register its own additional settings underneath this shared billing core.', 'subscriptionpro' ),
                                ],
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Gateway Toggles', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-link',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Available Gateways', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-shuffle',
                                            'data'  => [
                                                [ 'type' => 'toggle', 'name' => 'billing_gateway_manual_enabled', 'label' => __( 'Enable Manual / Offline Gateway', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_manual_enabled'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'billing_gateway_stripe_enabled', 'label' => __( 'Enable Stripe', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_stripe_enabled'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'billing_gateway_paypal_enabled', 'label' => __( 'Enable PayPal', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_paypal_enabled'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'billing_gateway_paddle_enabled', 'label' => __( 'Enable Paddle', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_paddle_enabled'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'billing_gateway_razorpay_enabled', 'label' => __( 'Enable Razorpay', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_razorpay_enabled'] ) ],
                                                [ 'type' => 'toggle', 'name' => 'billing_gateway_mollie_enabled', 'label' => __( 'Enable Mollie', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_gateway_mollie_enabled'] ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'invoices' => [
                            'title' => __( 'Invoices', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-file-invoice-dollar',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'title' => __( 'Invoices & Currency', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-file-invoice-dollar',
                                    'data'  => [
                                        [
                                            'type'  => 'card',
                                            'title' => __( 'Invoice Defaults', 'subscriptionpro' ),
                                            'icon'  => 'fa-solid fa-receipt',
                                            'data'  => [
                                                [ 'type' => 'select', 'name' => 'billing_currency', 'label' => __( 'Default Currency', 'subscriptionpro' ), 'value' => (string) ( $settings['billing_currency'] ?? 'USD' ), 'options' => [ [ 'value' => 'USD', 'label' => 'USD' ], [ 'value' => 'EUR', 'label' => 'EUR' ], [ 'value' => 'GBP', 'label' => 'GBP' ], [ 'value' => 'INR', 'label' => 'INR' ], [ 'value' => 'AUD', 'label' => 'AUD' ], [ 'value' => 'CAD', 'label' => 'CAD' ] ] ],
                                                [ 'type' => 'text', 'name' => 'billing_invoice_prefix', 'label' => __( 'Invoice Prefix', 'subscriptionpro' ), 'value' => (string) ( $settings['billing_invoice_prefix'] ?? 'INV' ) ],
                                                [ 'type' => 'toggle', 'name' => 'billing_pdf_enabled', 'label' => __( 'Enable PDF Downloads', 'subscriptionpro' ), 'value' => ! empty( $settings['billing_pdf_enabled'] ) ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'recovery' => [
                            'title' => __( 'Tax & Dunning', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-calculator',
                            'data'  => [
                                [
                                    'type'  => 'section',
                                    'class' => 'subscriptionpro-billing-recovery-section',
                                    'title' => __( 'Recovery & Tax Rules', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-shield-halved',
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
                ],
            ],
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-billing-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_billing_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Billing Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
