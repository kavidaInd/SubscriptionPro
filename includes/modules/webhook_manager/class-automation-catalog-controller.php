<?php
/**
 * Automation catalogue and subscription routes.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AutomationCatalogController {

    private Plugin $plugin;

    private WebhookManagerModule $module;

    private OutboundWebhooksTable $table;

    public function __construct( Plugin $plugin, WebhookManagerModule $module ) {
        $this->plugin = $plugin;
        $this->module = $module;
        $this->table  = new OutboundWebhooksTable();
    }

    public function register_routes(): void {
        register_rest_route(
            'subscriptionpro/v1',
            '/automation/events',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_events' ],
                'permission_callback' => '__return_true',
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/automation/sample/(?P<event>[a-zA-Z0-9._-]+)',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_sample_payload' ],
                'permission_callback' => '__return_true',
            ]
        );

        register_rest_route(
            'subscriptionpro/v1',
            '/automation/subscribe',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'create_subscription' ],
                'permission_callback' => [ $this, 'can_manage_automation_subscriptions' ],
            ]
        );
    }

    public function get_events( \WP_REST_Request $request ): \WP_REST_Response {
        unset( $request );

        $events = [];

        foreach ( $this->get_event_map() as $event_type => $definition ) {
            $events[] = [
                'event'       => $event_type,
                'label'       => $definition['label'],
                'description' => $definition['description'],
                'sample_url'  => rest_url( 'subscriptionpro/v1/automation/sample/' . rawurlencode( $event_type ) ),
            ];
        }

        return new \WP_REST_Response(
            [
                'success' => true,
                'events'  => $events,
            ]
        );
    }

    public function get_sample_payload( \WP_REST_Request $request ): \WP_REST_Response {
        $event_type = sanitize_text_field( (string) $request['event'] );
        $event_map  = $this->get_event_map();

        if ( ! isset( $event_map[ $event_type ] ) ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => __( 'Automation event not found.', 'subscriptionpro' ),
                ],
                404
            );
        }

        return new \WP_REST_Response(
            [
                'success' => true,
                'event'   => $event_type,
                'sample'  => [
                    'event'     => $event_type,
                    'timestamp' => time(),
                    'data'      => $event_map[ $event_type ]['sample'],
                ],
            ]
        );
    }

    public function create_subscription( \WP_REST_Request $request ): \WP_REST_Response {
        $url         = esc_url_raw( (string) $request->get_param( 'webhook_url' ) );
        $name        = sanitize_text_field( (string) $request->get_param( 'name' ) );
        $events      = $request->get_param( 'events' );
        $timeout     = max( 1, (int) $request->get_param( 'timeout_seconds' ) );
        $retry_count = max( 0, (int) $request->get_param( 'retry_count' ) );

        if ( is_string( $events ) ) {
            $events = preg_split( '/[\s,]+/', $events ) ?: [];
        }

        $events = array_values(
            array_filter(
                array_map( 'sanitize_text_field', (array) $events ),
                fn( $event ) => isset( $this->get_event_map()[ $event ] )
            )
        );

        if ( '' === $url || ! wp_http_validate_url( $url ) ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => __( 'A valid webhook URL is required.', 'subscriptionpro' ),
                ],
                422
            );
        }

        if ( empty( $events ) ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => __( 'Please select at least one automation event.', 'subscriptionpro' ),
                ],
                422
            );
        }

        $webhook_id = (int) $this->table->insert(
            [
                'name'            => '' !== $name ? $name : __( 'Automation Endpoint', 'subscriptionpro' ),
                'url'             => $url,
                'secret'          => wp_generate_password( 32, false, false ),
                'events'          => $events,
                'timeout_seconds' => $timeout,
                'retry_count'     => $retry_count,
                'is_active'       => 1,
                'metadata'        => [
                    'source'   => 'automation_catalog',
                    'platform' => sanitize_text_field( (string) $request->get_param( 'platform' ) ),
                ],
                'created_at'      => current_time( 'mysql' ),
                'updated_at'      => current_time( 'mysql' ),
            ]
        );

        if ( $webhook_id <= 0 ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'message' => __( 'The automation subscription could not be created.', 'subscriptionpro' ),
                ],
                500
            );
        }

        return new \WP_REST_Response(
            [
                'success'    => true,
                'webhook_id' => $webhook_id,
                'events'     => $events,
                'manage_url' => admin_url(
                    add_query_arg(
                        [
                            'page'       => 'subscriptionpro-dashboard',
                            'ug_page'    => 'webhooks',
                            'webhook_id' => $webhook_id,
                        ],
                        'admin.php'
                    )
                ),
            ],
            201
        );
    }

    public function can_manage_automation_subscriptions( \WP_REST_Request $request ) {
        unset( $request );

        if ( current_user_can( $this->plugin->get_capability() ) ) {
            return true;
        }

        return new \WP_Error(
            'subscriptionpro_automation_forbidden',
            __( 'You do not have permission to manage automation endpoints.', 'subscriptionpro' ),
            [ 'status' => 403 ]
        );
    }

    private function get_event_map(): array {
        return [
            'subscription.created' => [
                'label'       => __( 'Subscription Created', 'subscriptionpro' ),
                'description' => __( 'Fires when a new subscription record is created for a customer.', 'subscriptionpro' ),
                'sample'      => [
                    'subscription_id' => 101,
                    'user_id'         => 12,
                    'plan_id'         => 3,
                    'status'          => 'active',
                    'gateway'         => 'stripe',
                ],
            ],
            'subscription.cancelled' => [
                'label'       => __( 'Subscription Cancelled', 'subscriptionpro' ),
                'description' => __( 'Fires when a subscription is cancelled immediately or at period end.', 'subscriptionpro' ),
                'sample'      => [
                    'subscription_id'      => 101,
                    'user_id'              => 12,
                    'status'               => 'cancelled',
                    'cancel_at_period_end' => false,
                ],
            ],
            'subscription.renewed' => [
                'label'       => __( 'Subscription Renewed', 'subscriptionpro' ),
                'description' => __( 'Fires after a renewal payment is recorded for an active subscription.', 'subscriptionpro' ),
                'sample'      => [
                    'subscription_id'      => 101,
                    'invoice_id'           => 202,
                    'current_period_start' => gmdate( 'Y-m-d H:i:s' ),
                    'current_period_end'   => gmdate( 'Y-m-d H:i:s', strtotime( '+1 month' ) ),
                ],
            ],
            'invoice.paid' => [
                'label'       => __( 'Invoice Paid', 'subscriptionpro' ),
                'description' => __( 'Fires when an invoice is paid successfully.', 'subscriptionpro' ),
                'sample'      => [
                    'invoice_id'     => 202,
                    'subscription_id'=> 101,
                    'total'          => 49.00,
                    'currency'       => 'USD',
                    'status'         => 'paid',
                ],
            ],
            'invoice.failed' => [
                'label'       => __( 'Invoice Failed', 'subscriptionpro' ),
                'description' => __( 'Fires when an invoice payment fails and dunning or retry logic begins.', 'subscriptionpro' ),
                'sample'      => [
                    'invoice_id'      => 202,
                    'subscription_id' => 101,
                    'status'          => 'failed',
                    'gateway'         => 'stripe',
                ],
            ],
            'subscription.plan_changed' => [
                'label'       => __( 'Subscription Plan Changed', 'subscriptionpro' ),
                'description' => __( 'Fires when a customer upgrades or downgrades between plans.', 'subscriptionpro' ),
                'sample'      => [
                    'subscription_id' => 101,
                    'old_plan_id'     => 2,
                    'new_plan_id'     => 3,
                    'mode'            => 'immediate',
                ],
            ],
            'license.issued' => [
                'label'       => __( 'License Issued', 'subscriptionpro' ),
                'description' => __( 'Fires when a new license key is generated for a customer purchase.', 'subscriptionpro' ),
                'sample'      => [
                    'license_id' => 88,
                    'user_id'    => 12,
                    'status'     => 'active',
                    'key'        => 'SPRO-ABCD-EFGH-JKLM',
                ],
            ],
            'affiliate.payout_processed' => [
                'label'       => __( 'Affiliate Payout Processed', 'subscriptionpro' ),
                'description' => __( 'Fires when an affiliate payout batch is marked as processed.', 'subscriptionpro' ),
                'sample'      => [
                    'payout_id'     => 17,
                    'affiliate_id'  => 9,
                    'amount'        => 129.00,
                    'currency'      => 'USD',
                    'payment_state' => 'paid',
                ],
            ],
        ];
    }
}
