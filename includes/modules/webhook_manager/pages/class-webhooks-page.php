<?php
/**
 * Webhooks page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\webhook_manager\WebhookManagerModule;
use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhooksPage extends BasePage {

    private WebhookManagerModule $module;

    public function __construct( Plugin $plugin, WebhookManagerModule $module ) {
        $this->module = $module;
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode = $this->is_soft_gated_module_preview( 'webhook_manager' );
        $table    = new OutboundWebhooksTable();
        $editing_id = isset( $_GET['webhook_id'] ) ? absint( wp_unslash( (string) $_GET['webhook_id'] ) ) : 0;
        $editing  = ! $preview_mode && $editing_id > 0 ? $table->find( $editing_id ) : null;
        $webhooks = $preview_mode ? [] : $table->find_where( [], 300, 0 );
        $rows     = [];
        $active_count = 0;
        $inactive_count = 0;
        $event_usage = [];

        foreach ( $webhooks as $webhook ) {
            if ( ! empty( $webhook['is_active'] ) ) {
                $active_count++;
            } else {
                $inactive_count++;
            }

            foreach ( (array) ( $webhook['events'] ?? [] ) as $event_name ) {
                $event_name = (string) $event_name;

                if ( '' === $event_name ) {
                    continue;
                }

                $event_usage[ $event_name ] = (int) ( $event_usage[ $event_name ] ?? 0 ) + 1;
            }

            $rows[] = [
                'name'    => esc_html( (string) $webhook['name'] ),
                'url'     => esc_html( wp_parse_url( (string) $webhook['url'], PHP_URL_HOST ) ?: (string) $webhook['url'] ),
                'events'  => esc_html( implode( ', ', array_slice( (array) ( $webhook['events'] ?? [] ), 0, 3 ) ) . ( count( (array) ( $webhook['events'] ?? [] ) ) > 3 ? '…' : '' ) ),
                'status'  => [
                    'content' => ! empty( $webhook['is_active'] ) ? __( 'Active', 'subscriptionpro' ) : __( 'Inactive', 'subscriptionpro' ),
                    'class'   => ! empty( $webhook['is_active'] ) ? 'success' : 'warning',
                ],
                'actions' => $this->row_actions(
                    [
                        $this->create_url_button( __( 'Edit', 'subscriptionpro' ), $this->get_page_url( 'webhooks', [ 'webhook_id' => (int) $webhook['id'] ] ), 'secondary', 'fa-solid fa-pen-to-square' ),
                        $this->create_ajax_button( __( 'Send Test', 'subscriptionpro' ), 'subscriptionpro_send_test_webhook', [ 'webhook_id' => (int) $webhook['id'] ], 'secondary', 'fa-solid fa-paper-plane' ),
                    ]
                ),
            ];
        }

        $event_options = [];

        foreach ( $this->module->get_supported_events() as $event ) {
            $event_options[ $event ] = $event;
        }

        arsort( $event_usage );
        $event_usage = array_slice( $event_usage, 0, 6, true );

        if ( $preview_mode ) {
            $active_count = 3;
            $inactive_count = 1;
            $event_usage = [
                'invoice.paid'           => 3,
                'subscription.renewed'   => 2,
                'license.activated'      => 2,
                'affiliate.referral'     => 1,
            ];
            $rows = [
                [
                    'name'    => __( 'CRM Sync', 'subscriptionpro' ),
                    'url'     => 'hooks.example-crm.com',
                    'events'  => 'invoice.paid, subscription.renewed',
                    'status'  => [ 'content' => __( 'Active', 'subscriptionpro' ), 'class' => 'success' ],
                    'actions' => '',
                ],
                [
                    'name'    => __( 'Warehouse', 'subscriptionpro' ),
                    'url'     => 'api.example-warehouse.com',
                    'events'  => 'license.activated, invoice.paid',
                    'status'  => [ 'content' => __( 'Inactive', 'subscriptionpro' ), 'class' => 'warning' ],
                    'actions' => '',
                ],
            ];
        }

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-webhooks',
            'page_slug' => 'webhooks',
            'class'     => 'subscriptionpro-webhook-manager-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Webhooks', 'subscriptionpro' ),
                'subtitle' => __( 'Register outbound endpoints, choose which platform events should be sent, and verify signatures with a shared secret.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-plug-circle-bolt',
                'actions'  => [
                    $this->create_url_button( __( 'Delivery Log', 'subscriptionpro' ), $this->get_page_url( 'webhook-delivery-log' ), 'secondary', 'fa-solid fa-clock-rotate-left' ),
                ],
            ],
            'data'      => $this->prepend_soft_gated_module_notice(
                'webhook_manager',
                __( 'Webhook Manager', 'subscriptionpro' ),
                [
                    $preview_mode ? [
                        'type'       => 'alert-box',
                        'alert_type' => 'info',
                        'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                        'message'    => __( 'This webhook dashboard is showing example endpoint activity only. Activate Pro to inspect and manage live outbound webhook destinations.', 'subscriptionpro' ),
                    ] : null,
                    [
                    'type'  => 'section',
                    'title' => __( 'Webhook Snapshot', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-chart-pie',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '20px',
                            'items'   => [
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Endpoint Status', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-pie',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'doughnut',
                                                'height'     => '260px',
                                                'labels'     => [
                                                    __( 'Active', 'subscriptionpro' ),
                                                    __( 'Inactive', 'subscriptionpro' ),
                                                ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Endpoints', 'subscriptionpro' ),
                                                        'data'            => [ $active_count, $inactive_count ],
                                                        'backgroundColor' => [ '#20a464', '#c8d3e3' ],
                                                        'borderWidth'     => 0,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'span'      => 6,
                                    'component' => [
                                        'type'  => 'card',
                                        'title' => __( 'Most Subscribed Events', 'subscriptionpro' ),
                                        'icon'  => 'fa-solid fa-chart-column',
                                        'data'  => [
                                            [
                                                'type'       => 'chart',
                                                'chart_type' => 'bar',
                                                'height'     => '260px',
                                                'labels'     => ! empty( $event_usage ) ? array_keys( $event_usage ) : [ __( 'No Events', 'subscriptionpro' ) ],
                                                'datasets'   => [
                                                    [
                                                        'label'           => __( 'Endpoints', 'subscriptionpro' ),
                                                        'data'            => ! empty( $event_usage ) ? array_values( $event_usage ) : [ 0 ],
                                                        'backgroundColor' => '#1f7ae0',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'editor' => [
                            'title' => $editing ? __( 'Edit Webhook', 'subscriptionpro' ) : __( 'Create Webhook', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-pen-to-square',
                            'data'  => [
                                [
                                    'type'    => 'grid',
                                    'columns' => 12,
                                    'gap'     => '20px',
                                    'items'   => [
                                        [
                                            'span'      => 8,
                                            'component' => [
                                                'type'  => 'card',
                                                'title' => __( 'Endpoint Configuration', 'subscriptionpro' ),
                                                'icon'  => 'fa-solid fa-link',
                                                'data'  => array_values(
                                                    array_filter(
                                                        [
                                                            $editing ? [ 'type' => 'text', 'name' => 'webhook_id', 'label' => __( 'Webhook ID', 'subscriptionpro' ), 'value' => (string) ( $editing['id'] ?? '' ), 'readonly' => true ] : null,
                                                            [ 'type' => 'text', 'name' => 'name', 'label' => __( 'Name', 'subscriptionpro' ), 'value' => (string) ( $editing['name'] ?? '' ) ],
                                                            [ 'type' => 'text', 'name' => 'url', 'label' => __( 'URL', 'subscriptionpro' ), 'value' => (string) ( $editing['url'] ?? '' ) ],
                                                            [ 'type' => 'text', 'name' => 'secret', 'label' => __( 'Secret', 'subscriptionpro' ), 'value' => (string) ( $editing['secret'] ?? wp_generate_password( 32, false, false ) ), 'description' => __( 'SubscriptionPro signs each payload with this secret so the receiver can verify authenticity.', 'subscriptionpro' ) ],
                                                            [ 'type' => 'number', 'name' => 'timeout_seconds', 'label' => __( 'Timeout (seconds)', 'subscriptionpro' ), 'value' => (int) ( $editing['timeout_seconds'] ?? 10 ), 'min' => 1, 'step' => 1 ],
                                                            [ 'type' => 'number', 'name' => 'retry_count', 'label' => __( 'Retry Count', 'subscriptionpro' ), 'value' => (int) ( $editing['retry_count'] ?? 3 ), 'min' => 0, 'step' => 1 ],
                                                            [ 'type' => 'toggle', 'name' => 'is_active', 'label' => __( 'Webhook is active', 'subscriptionpro' ), 'value' => ! isset( $editing['is_active'] ) || ! empty( $editing['is_active'] ) ],
                                                            [
                                                                'type'        => 'checkbox',
                                                                'name'        => 'events',
                                                                'label'       => __( 'Events', 'subscriptionpro' ),
                                                                'description' => __( 'Choose which platform events should be delivered to this endpoint.', 'subscriptionpro' ),
                                                                'value'       => (array) ( $editing['events'] ?? [] ),
                                                                'options'     => $event_options,
                                                            ],
                                                        ]
                                                    )
                                                ),
                                            ],
                                        ],
                                        [
                                            'span'      => 4,
                                            'component' => [
                                                'type'  => 'card',
                                                'title' => __( 'Signing & Delivery Notes', 'subscriptionpro' ),
                                                'icon'  => 'fa-solid fa-shield-halved',
                                                'data'  => [
                                                    [
                                                        'type'       => 'alert-box',
                                                        'alert_type' => 'info',
                                                        'title'      => __( 'Recommended Setup', 'subscriptionpro' ),
                                                        'message'    => __( 'Start by saving the endpoint, then send a test event from the registry to confirm the receiver accepts the signature and responds in time.', 'subscriptionpro' ),
                                                    ],
                                                    [
                                                        'type'  => 'list',
                                                        'items' => [
                                                            [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Use one secret per endpoint so compromised integrations can be rotated independently.', 'subscriptionpro' ) ],
                                                            [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Lower timeouts are better for fast APIs, while higher retries help unstable receivers.', 'subscriptionpro' ) ],
                                                            [ 'icon' => 'fa-solid fa-check', 'text' => __( 'Pick only the events the remote system really needs to reduce delivery noise.', 'subscriptionpro' ) ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'registry' => [
                            'title' => __( 'Registered Endpoints', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Webhook Registry', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-list-check',
                                    'data'  => [
                                        [
                                            'type'        => 'data-table',
                                            'id'          => 'subscriptionpro-webhook-registry',
                                            'title'       => __( 'Webhook Registry', 'subscriptionpro' ),
                                            'columns'     => [
                                                'name'    => [ 'title' => __( 'Name', 'subscriptionpro' ) ],
                                                'url'     => [ 'title' => __( 'URL', 'subscriptionpro' ) ],
                                                'events'  => [ 'title' => __( 'Events', 'subscriptionpro' ) ],
                                                'status'  => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'actions' => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'        => $rows,
                                            'searchable'  => true,
                                            'search_placeholder' => __( 'Search endpoint names, hosts, events, or statuses…', 'subscriptionpro' ),
                                            'pagination'  => [ 'enabled' => count( $rows ) > 10, 'page_size' => 10 ],
                                            'empty_state' => [
                                                'title'       => __( 'No webhook endpoints exist yet.', 'subscriptionpro' ),
                                                'description' => __( 'Create an outbound endpoint to start delivering billing, licensing, and affiliate events to external systems.', 'subscriptionpro' ),
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]
            ),
            'form'      => [
                'enable' => true,
                'id'     => 'subscriptionpro-webhook-form',
                'ajax'   => true,
                'action' => 'subscriptionpro_save_webhook',
                'nonce'  => $this->create_nonce(),
                'submit' => [
                    'text'         => $editing ? __( 'Update Webhook', 'subscriptionpro' ) : __( 'Save Webhook', 'subscriptionpro' ),
                    'button_style' => 'primary',
                    'icon'         => 'fa-solid fa-floppy-disk',
                ],
            ],
        ];
    }
}
