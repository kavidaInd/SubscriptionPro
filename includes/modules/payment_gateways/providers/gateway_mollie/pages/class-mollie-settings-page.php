<?php
/**
 * Mollie settings page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_mollie\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MollieSettingsPage extends BasePage {

    public function __construct( Plugin $plugin ) {
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $settings    = $this->settings->get_module_settings( 'mollie' );
        $billing     = $this->settings->get_module_settings( 'billing' );
        $webhook_url = home_url( '/subscriptionpro/webhook/mollie/' );
        $api_key     = (string) ( $settings['mollie_api_key'] ?? '' );
        $mode        = str_starts_with( $api_key, 'live_' ) ? 'live' : 'test';

        $page_data = [
            empty( $billing['billing_gateway_mollie_enabled'] )
                ? [
                    'type'       => 'alert-box',
                    'alert_type' => 'warning',
                    'title'      => __( 'Mollie Is Disabled In Billing Core', 'subscriptionpro' ),
                    'message'    => __( 'The Mollie module is installed and ready, but checkout stays hidden until Mollie is enabled in Billing Settings → Gateways.', 'subscriptionpro' ),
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
                                            'name'        => 'mollie_api_key',
                                            'label'       => __( 'API Key', 'subscriptionpro' ),
                                            'value'       => $api_key,
                                            'description' => __( 'Paste your Mollie API key. Keys starting with `live_` are treated as live, while `test_` keys are treated as test mode automatically.', 'subscriptionpro' ),
                                        ],
                                    ],
                                ],
                            ],
                            [
                                'span'      => 5,
                                'component' => [
                                    'type'  => 'card',
                                    'title' => __( 'Runtime Details', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-circle-info',
                                    'data'  => [
                                        [
                                            'type'  => 'list',
                                            'items' => [
                                                [ 'icon' => 'fa-solid fa-check', 'text' => sprintf( __( 'Detected mode: %s', 'subscriptionpro' ), esc_html( ucfirst( $mode ) ) ) ],
                                            ],
                                        ],
                                        [
                                            'type'        => 'text',
                                            'name'        => 'mollie_webhook_url_display',
                                            'label'       => __( 'Webhook URL', 'subscriptionpro' ),
                                            'value'       => $webhook_url,
                                            'readonly'    => true,
                                            'description' => __( 'Mollie posts the payment ID to this endpoint so SubscriptionPro can fetch the payment status and sync the billing lifecycle.', 'subscriptionpro' ),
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
                'icon'  => 'fa-solid fa-link',
                'data'  => [
                    [
                        'type'  => 'card',
                        'title' => __( 'How Mollie Hooks Into Billing Core', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-circle-info',
                        'data'  => [
                            [
                                'type'  => 'list',
                                'items' => [
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Mollie webhooks send only the payment ID, and the module fetches the payment details before updating subscription state.', 'subscriptionpro' ) ],
                                    [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Paid, failed, expired, and canceled statuses map into the same billing invoice and subscription flow used by the other gateways.', 'subscriptionpro' ) ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-mollie-settings',
            'page_slug' => 'mollie-settings',
            'class'     => 'subscriptionpro-mollie-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Mollie Gateway', 'subscriptionpro' ),
                'subtitle' => __( 'Manage your Mollie API key and webhook endpoint from the shared SubscriptionPro billing shell.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-credit-card',
                'actions'  => [
                    $this->create_url_button( __( 'Back to Billing', 'subscriptionpro' ), $this->get_page_url( 'billing-dashboard' ), 'secondary', 'fa-solid fa-arrow-left' ),
                    $this->create_ajax_button( __( 'Test Connection', 'subscriptionpro' ), 'subscriptionpro_mollie_test_connection', [], 'primary', 'fa-solid fa-plug' ),
                ],
            ],
            'data'      => array_values( array_filter( $page_data ) ),
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-mollie-settings-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_mollie_save_settings',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => __( 'Save Mollie Settings', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
