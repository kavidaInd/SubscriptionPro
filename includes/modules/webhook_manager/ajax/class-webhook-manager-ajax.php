<?php
/**
 * Webhook manager AJAX handlers.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager\ajax;

use SubscriptionPro\modules\core\AbstractAjaxHandler;
use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;
use SubscriptionPro\modules\webhook_manager\db\WebhookDeliveriesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookManagerAjax extends AbstractAjaxHandler {

    protected const NONCE = 'subscriptionpro_admin_nonce';

    public function register(): void {
        $this->register_actions(
            [
                'subscriptionpro_save_webhook'         => [ 'handler' => [ $this, 'handle_save_webhook' ], 'cap' => 'manage_options' ],
                'subscriptionpro_send_test_webhook'    => [ 'handler' => [ $this, 'handle_send_test_webhook' ], 'cap' => 'manage_options' ],
                'subscriptionpro_retry_webhook'        => [ 'handler' => [ $this, 'handle_retry_webhook' ], 'cap' => 'manage_options' ],
            ]
        );
    }

    public function handle_save_webhook(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'webhook_manager', __( 'Webhook Manager', 'subscriptionpro' ), __( 'save webhook endpoints', 'subscriptionpro' ) );

        $webhook_id = isset( $_POST['webhook_id'] ) ? absint( wp_unslash( (string) $_POST['webhook_id'] ) ) : 0;
        $events     = isset( $_POST['events'] ) ? wp_unslash( $_POST['events'] ) : [];

        if ( is_string( $events ) ) {
            $events = preg_split( '/[\s,]+/', $events ) ?: [];
        }

        $data = [
            'name'            => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
            'url'             => isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['url'] ) ) : '',
            'secret'          => isset( $_POST['secret'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['secret'] ) ) : wp_generate_password( 32, false, false ),
            'events'          => array_values( array_filter( array_map( 'sanitize_text_field', (array) $events ) ) ),
            'timeout_seconds' => isset( $_POST['timeout_seconds'] ) ? max( 1, absint( wp_unslash( (string) $_POST['timeout_seconds'] ) ) ) : 10,
            'retry_count'     => isset( $_POST['retry_count'] ) ? max( 0, absint( wp_unslash( (string) $_POST['retry_count'] ) ) ) : 3,
            'is_active'       => ! empty( $_POST['is_active'] ),
            'updated_at'      => current_time( 'mysql' ),
        ];

        $table = new OutboundWebhooksTable();

        if ( $webhook_id > 0 ) {
            $existing = $table->find( $webhook_id );

            if ( $existing && empty( $data['secret'] ) ) {
                $data['secret'] = (string) ( $existing['secret'] ?? '' );
            }

            $table->update( $webhook_id, $data );
        } else {
            $data['created_at'] = current_time( 'mysql' );
            $webhook_id         = (int) $table->insert( $data );
        }

        $this->send_success(
            [
                'message'    => __( 'Webhook saved.', 'subscriptionpro' ),
                'webhook_id' => $webhook_id,
                'redirect'   => add_query_arg(
                    [
                        'page'       => 'subscriptionpro-dashboard',
                        'ug_page'    => 'webhooks',
                        'webhook_id' => $webhook_id,
                    ],
                    admin_url( 'admin.php' )
                ),
            ]
        );
    }

    public function handle_send_test_webhook(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'webhook_manager', __( 'Webhook Manager', 'subscriptionpro' ), __( 'send test webhooks', 'subscriptionpro' ) );

        $webhook_id = isset( $_POST['webhook_id'] ) ? absint( wp_unslash( (string) $_POST['webhook_id'] ) ) : 0;
        $module     = $this->plugin->modules->get( 'webhook_manager' );

        if ( ! $module ) {
            $this->send_error( __( 'Webhook manager is unavailable.', 'subscriptionpro' ), 500, 'module_unavailable' );
        }

        $result = $module->dispatcher()->deliver(
            $webhook_id,
            'ping',
            [
                '__delivery_key'  => wp_generate_uuid4(),
                '__attempt_count' => 1,
                'message'         => __( 'This is a test webhook event from SubscriptionPro.', 'subscriptionpro' ),
            ]
        );

        if ( empty( $result['success'] ) ) {
            $this->send_error( __( 'Test event failed.', 'subscriptionpro' ), 400, 'test_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Test event delivered.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }

    public function handle_retry_webhook(): void {
        $this->verify_cap( 'manage_options' );
        $this->require_module_write_access( 'webhook_manager', __( 'Webhook Manager', 'subscriptionpro' ), __( 'retry webhook deliveries', 'subscriptionpro' ) );

        $delivery_id = isset( $_POST['delivery_id'] ) ? absint( wp_unslash( (string) $_POST['delivery_id'] ) ) : 0;
        $delivery    = ( new WebhookDeliveriesTable() )->find( $delivery_id );
        $module      = $this->plugin->modules->get( 'webhook_manager' );

        if ( ! $delivery || ! $module ) {
            $this->send_error( __( 'Delivery record not found.', 'subscriptionpro' ), 404, 'delivery_not_found' );
        }

        $payload = is_array( $delivery['payload'] ?? null ) ? $delivery['payload'] : [];
        $result  = $module->dispatcher()->deliver(
            (int) ( $delivery['webhook_id'] ?? 0 ),
            (string) ( $delivery['event_type'] ?? '' ),
            [
                '__delivery_key'  => (string) ( $delivery['delivery_key'] ?? wp_generate_uuid4() ),
                '__attempt_count' => max( 1, (int) ( $delivery['attempt_count'] ?? 1 ) ) + 1,
            ] + ( is_array( $payload['data'] ?? null ) ? $payload['data'] : [] )
        );

        if ( empty( $result['success'] ) ) {
            $this->send_error( __( 'Webhook retry failed.', 'subscriptionpro' ), 400, 'retry_failed' );
        }

        $this->send_success(
            [
                'message' => __( 'Webhook retry delivered.', 'subscriptionpro' ),
                'reload'  => 150,
            ]
        );
    }
}
