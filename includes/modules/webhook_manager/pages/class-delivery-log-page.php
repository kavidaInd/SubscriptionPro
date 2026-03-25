<?php
/**
 * Delivery log page.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager\pages;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\core\BasePage;
use SubscriptionPro\modules\webhook_manager\WebhookManagerModule;
use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;
use SubscriptionPro\modules\webhook_manager\db\WebhookDeliveriesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DeliveryLogPage extends BasePage {

    private WebhookManagerModule $module;

    public function __construct( Plugin $plugin, WebhookManagerModule $module ) {
        $this->module = $module;
        parent::__construct( $plugin );
        $this->ajax_nonce_action = 'subscriptionpro_admin_nonce';
    }

    public function get_scheme( $context ): array {
        unset( $context );

        $preview_mode     = $this->is_soft_gated_module_preview( 'webhook_manager' );
        $deliveries_table = new WebhookDeliveriesTable();
        $webhooks_table   = new OutboundWebhooksTable();
        $status_filter    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : '';
        $selected_id      = isset( $_GET['delivery_id'] ) ? absint( wp_unslash( (string) $_GET['delivery_id'] ) ) : 0;
        $conditions       = [];

        if ( in_array( $status_filter, [ 'success', 'failed' ], true ) ) {
            $conditions['status'] = $status_filter;
        }

        $deliveries = $preview_mode ? [] : $deliveries_table->find_where( $conditions, 200, 0 );
        $selected   = $preview_mode ? $this->preview_selected_delivery() : ( $selected_id > 0 ? $deliveries_table->find( $selected_id ) : null );
        $webhooks   = $preview_mode ? [] : $webhooks_table->find_where( [], 500, 0 );
        $names      = [];
        $rows       = [];
        $successes  = 0;
        $failures   = 0;
        $avg_ms     = 0;

        foreach ( $webhooks as $webhook ) {
            $names[ (int) $webhook['id'] ] = (string) $webhook['name'];
        }

        if ( $preview_mode ) {
            $names = [
                1 => 'Renewal Events',
                2 => 'License Sync',
                3 => 'Affiliate Events',
            ];
            $rows = [
                [
                    'webhook'       => 'Renewal Events',
                    'event_type'    => 'invoice.paid',
                    'status'        => [ 'content' => __( 'Delivered', 'subscriptionpro' ), 'class' => 'success' ],
                    'response_code' => 200,
                    'duration'      => '184 ms',
                    'created_at'    => '2026-03-18 09:41',
                    'actions'       => '—',
                ],
                [
                    'webhook'       => 'License Sync',
                    'event_type'    => 'license.created',
                    'status'        => [ 'content' => __( 'Delivered', 'subscriptionpro' ), 'class' => 'success' ],
                    'response_code' => 202,
                    'duration'      => '122 ms',
                    'created_at'    => '2026-03-18 10:12',
                    'actions'       => '—',
                ],
                [
                    'webhook'       => 'Affiliate Events',
                    'event_type'    => 'referral.approved',
                    'status'        => [ 'content' => __( 'Failed', 'subscriptionpro' ), 'class' => 'danger' ],
                    'response_code' => 500,
                    'duration'      => '911 ms',
                    'created_at'    => '2026-03-18 11:07',
                    'actions'       => '—',
                ],
            ];
            $successes = 2;
            $failures  = 1;
            $avg_ms    = 406;
        }

        foreach ( $deliveries as $delivery ) {
            $avg_ms += (int) $delivery['duration_ms'];

            if ( 'success' === ( $delivery['status'] ?? '' ) ) {
                ++$successes;
            } else {
                ++$failures;
            }

            $rows[] = [
                'webhook'       => esc_html( $names[ (int) $delivery['webhook_id'] ] ?? __( 'Unknown', 'subscriptionpro' ) ),
                'event_type'    => esc_html( (string) $delivery['event_type'] ),
                'status'        => [
                    'content' => 'success' === ( $delivery['status'] ?? '' ) ? __( 'Delivered', 'subscriptionpro' ) : __( 'Failed', 'subscriptionpro' ),
                    'class'   => 'success' === ( $delivery['status'] ?? '' ) ? 'success' : 'danger',
                ],
                'response_code' => (int) $delivery['response_code'],
                'duration'      => esc_html( number_format_i18n( (int) $delivery['duration_ms'] ) . ' ms' ),
                'created_at'    => esc_html( $this->format_date_time( (string) ( $delivery['created_at'] ?? '' ) ) ),
                'actions'       => $this->row_actions(
                    [
                        $this->create_url_button(
                            __( 'Inspect', 'subscriptionpro' ),
                            $this->get_page_url(
                                'webhook-delivery-log',
                                array_filter(
                                    [
                                        'delivery_id' => (int) $delivery['id'],
                                        'status'      => $status_filter,
                                    ]
                                )
                            ),
                            'secondary',
                            'fa-solid fa-eye'
                        ),
                        $this->create_ajax_button(
                            __( 'Retry', 'subscriptionpro' ),
                            'subscriptionpro_retry_webhook',
                            [ 'delivery_id' => (int) $delivery['id'] ],
                            'secondary',
                            'fa-solid fa-rotate-right',
                            __( 'Retry this webhook delivery now?', 'subscriptionpro' )
                        ),
                    ]
                ),
            ];
        }

        $count  = count( $deliveries );
        $avg_ms = $count > 0 ? (int) round( $avg_ms / $count ) : 0;

        return [
            'type'      => 'page',
            'id'        => 'subscriptionpro-webhook-delivery-log',
            'page_slug' => 'webhook-delivery-log',
            'class'     => 'subscriptionpro-webhook-manager-admin subscriptionpro-page-no-sidebar',
            'header'    => [
                'title'    => __( 'Delivery Log', 'subscriptionpro' ),
                'subtitle' => __( 'Review response codes, latency, payload snapshots, and manually retry failed deliveries from one place.', 'subscriptionpro' ),
                'icon'     => 'fa-solid fa-clock-rotate-left',
                'actions'  => $preview_mode ? [] : [
                    $this->create_url_button( __( 'Manage Webhooks', 'subscriptionpro' ), $this->get_page_url( 'webhooks' ), 'secondary', 'fa-solid fa-plug-circle-bolt' ),
                ],
            ],
            'data'      => array_values(
                array_filter(
                    [
                        $preview_mode ? [
                            'type'       => 'alert-box',
                            'alert_type' => 'info',
                            'title'      => __( 'Preview Data Shown In Free Mode', 'subscriptionpro' ),
                            'message'    => __( 'This delivery log is showing sample webhook events and payloads. Upgrade your license to unlock live webhook observability.', 'subscriptionpro' ),
                        ] : null,
                [
                    'type'  => 'section',
                    'title' => __( 'Delivery Health', 'subscriptionpro' ),
                    'icon'  => 'fa-solid fa-signal',
                    'data'  => [
                        [
                            'type'    => 'grid',
                            'columns' => 12,
                            'gap'     => '16px',
                            'items'   => [
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Total Deliveries', 'subscriptionpro' ), 'value' => $count, 'icon' => 'fa-solid fa-paper-plane', 'class' => 'info' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Successful', 'subscriptionpro' ), 'value' => $successes, 'icon' => 'fa-solid fa-circle-check', 'class' => 'success' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Failed', 'subscriptionpro' ), 'value' => $failures, 'icon' => 'fa-solid fa-triangle-exclamation', 'class' => 'danger' ] ],
                                [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Average Duration', 'subscriptionpro' ), 'value' => number_format_i18n( $avg_ms ) . ' ms', 'icon' => 'fa-solid fa-stopwatch', 'class' => 'secondary' ] ],
                            ],
                        ],
                    ],
                ],
                [
                    'type' => 'tabs',
                    'tabs' => [
                        'log' => [
                            'title' => __( 'Delivery Registry', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-table-list',
                            'data'  => [
                                [
                                    'type'  => 'card',
                                    'title' => __( 'Delivery Registry', 'subscriptionpro' ),
                                    'icon'  => 'fa-solid fa-list-check',
                                    'data'  => [
                                        [
                                            'type'       => 'alert-box',
                                            'alert_type' => 'info',
                                            'title'      => __( 'Quick Filters', 'subscriptionpro' ),
                                            'message'    => __( 'Use the filter actions below to narrow the registry to successful or failed deliveries.', 'subscriptionpro' ),
                                            'actions'    => [
                                                $this->create_url_button( __( 'All', 'subscriptionpro' ), $this->get_page_url( 'webhook-delivery-log' ), 'secondary', 'fa-solid fa-layer-group' ),
                                                $this->create_url_button( __( 'Successful', 'subscriptionpro' ), $this->get_page_url( 'webhook-delivery-log', [ 'status' => 'success' ] ), 'secondary', 'fa-solid fa-circle-check' ),
                                                $this->create_url_button( __( 'Failed', 'subscriptionpro' ), $this->get_page_url( 'webhook-delivery-log', [ 'status' => 'failed' ] ), 'secondary', 'fa-solid fa-triangle-exclamation' ),
                                            ],
                                        ],
                                        [
                                            'type'        => 'data-table',
                                            'id'          => 'subscriptionpro-webhook-delivery-registry',
                                            'title'       => __( 'Delivery History', 'subscriptionpro' ),
                                            'columns'     => [
                                                'webhook'       => [ 'title' => __( 'Webhook', 'subscriptionpro' ) ],
                                                'event_type'    => [ 'title' => __( 'Event Type', 'subscriptionpro' ) ],
                                                'status'        => [ 'title' => __( 'Status', 'subscriptionpro' ) ],
                                                'response_code' => [ 'title' => __( 'Response', 'subscriptionpro' ) ],
                                                'duration'      => [ 'title' => __( 'Duration', 'subscriptionpro' ) ],
                                                'created_at'    => [ 'title' => __( 'Sent At', 'subscriptionpro' ) ],
                                                'actions'       => [ 'title' => __( 'Actions', 'subscriptionpro' ) ],
                                            ],
                                            'data'        => $rows,
                                            'searchable'  => true,
                                            'search_placeholder' => __( 'Search webhook names, event types, response codes, or statuses…', 'subscriptionpro' ),
                                            'pagination'  => [ 'enabled' => count( $rows ) > 15, 'page_size' => 15 ],
                                            'empty_state' => [
                                                'title'       => __( 'No deliveries have been logged yet.', 'subscriptionpro' ),
                                                'description' => __( 'Once webhooks are sent, their status, latency, and payload details will appear in this registry.', 'subscriptionpro' ),
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'details' => [
                            'title' => __( 'Payload Inspector', 'subscriptionpro' ),
                            'icon'  => 'fa-solid fa-magnifying-glass-chart',
                            'data'  => $this->details_tab_content( $selected, $names ),
                        ],
                    ],
                ],
                    ]
                )
            ),
        ];
    }

    private function preview_selected_delivery(): array {
        return [
            'webhook_id'     => 1,
            'event_type'     => 'invoice.paid',
            'status'         => 'success',
            'duration_ms'    => 184,
            'payload'        => [
                'event'   => 'invoice.paid',
                'invoice' => [ 'id' => 4012, 'number' => 'INV-24018', 'total' => 149.00 ],
                'user'    => [ 'id' => 52, 'email' => 'customer@example.com' ],
            ],
            'headers'        => [
                'Content-Type'       => 'application/json',
                'X-SubscriptionPro'  => 'preview-signature',
                'X-Webhook-Source'   => 'subscriptionpro',
            ],
            'response_body'  => '{"status":"accepted","job":"sync-1402"}',
        ];
    }

    private function details_tab_content( ?array $selected, array $webhook_names ): array {
        if ( empty( $selected ) ) {
            return [
                [
                    'type'       => 'alert-box',
                    'alert_type' => 'info',
                    'title'      => __( 'Choose a delivery to inspect', 'subscriptionpro' ),
                    'message'    => __( 'Select “Inspect” on any delivery row to view the exact payload, response body, and signature headers used for that request.', 'subscriptionpro' ),
                ],
            ];
        }

        $payload_json  = wp_json_encode( $selected['payload'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        $headers_json  = wp_json_encode( $selected['headers'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        $response_body = (string) ( $selected['response_body'] ?? '' );

        return [
            [
                'type'  => 'card',
                'title' => __( 'Selected Delivery', 'subscriptionpro' ),
                'icon'  => 'fa-solid fa-eye',
                'data'  => [
                    [
                        'type'    => 'grid',
                        'columns' => 12,
                        'gap'     => '16px',
                        'items'   => [
                            [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Webhook', 'subscriptionpro' ), 'value' => $webhook_names[ (int) $selected['webhook_id'] ] ?? __( 'Unknown', 'subscriptionpro' ), 'icon' => 'fa-solid fa-plug-circle-bolt', 'class' => 'secondary' ] ],
                            [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Event', 'subscriptionpro' ), 'value' => (string) $selected['event_type'], 'icon' => 'fa-solid fa-bell', 'class' => 'info' ] ],
                            [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Status', 'subscriptionpro' ), 'value' => 'success' === ( $selected['status'] ?? '' ) ? __( 'Delivered', 'subscriptionpro' ) : __( 'Failed', 'subscriptionpro' ), 'icon' => 'success' === ( $selected['status'] ?? '' ) ? 'fa-solid fa-circle-check' : 'fa-solid fa-triangle-exclamation', 'class' => 'success' === ( $selected['status'] ?? '' ) ? 'success' : 'danger' ] ],
                            [ 'span' => 3, 'component' => [ 'type' => 'stat-card', 'title' => __( 'Duration', 'subscriptionpro' ), 'value' => number_format_i18n( (int) $selected['duration_ms'] ) . ' ms', 'icon' => 'fa-solid fa-stopwatch', 'class' => 'secondary' ] ],
                        ],
                    ],
                    [
                        'type'  => 'card',
                        'title' => __( 'Payload', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-box-open',
                        'data'  => [
                            [
                                'type'    => 'html',
                                'content' => '<pre class="subscriptionpro-webhook-code-block">' . esc_html( (string) $payload_json ) . '</pre>',
                            ],
                        ],
                    ],
                    [
                        'type'  => 'card',
                        'title' => __( 'Request Headers', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-signature',
                        'data'  => [
                            [
                                'type'    => 'html',
                                'content' => '<pre class="subscriptionpro-webhook-code-block">' . esc_html( (string) $headers_json ) . '</pre>',
                            ],
                        ],
                    ],
                    [
                        'type'  => 'card',
                        'title' => __( 'Response Body', 'subscriptionpro' ),
                        'icon'  => 'fa-solid fa-arrow-right-to-bracket',
                        'data'  => [
                            [
                                'type'    => 'html',
                                'content' => '<pre class="subscriptionpro-webhook-code-block">' . esc_html( $response_body ) . '</pre>',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
