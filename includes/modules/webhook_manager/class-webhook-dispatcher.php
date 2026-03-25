<?php
/**
 * Webhook dispatcher.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\webhook_manager;

use SubscriptionPro\modules\webhook_manager\db\OutboundWebhooksTable;
use SubscriptionPro\modules\webhook_manager\db\WebhookDeliveriesTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookDispatcher {

    private OutboundWebhooksTable $webhooks;

    private WebhookDeliveriesTable $deliveries;

    public function __construct() {
        $this->webhooks   = new OutboundWebhooksTable();
        $this->deliveries = new WebhookDeliveriesTable();
    }

    public function dispatch( string $event_type, array $payload ): void {
        $event_type = sanitize_text_field( $event_type );
        $webhooks   = $this->webhooks->find_where( [ 'is_active' => 1 ], 500, 0 );

        foreach ( $webhooks as $webhook ) {
            $events = is_array( $webhook['events'] ?? null ) ? $webhook['events'] : [];

            if ( ! in_array( $event_type, $events, true ) ) {
                continue;
            }

            $delivery_payload = [
                '__delivery_key'  => wp_generate_uuid4(),
                '__attempt_count' => 1,
            ] + $payload;

            wp_schedule_single_event(
                time(),
                WebhookManagerModule::DELIVERY_HOOK,
                [ (int) $webhook['id'], $event_type, $delivery_payload ]
            );
        }
    }

    public function deliver( int $webhook_id, string $event_type, array $payload ): array {
        $webhook = $this->webhooks->find( $webhook_id );

        if ( ! $webhook || empty( $webhook['is_active'] ) ) {
            return [
                'success' => false,
                'message' => __( 'Webhook endpoint not found or inactive.', 'subscriptionpro' ),
            ];
        }

        $delivery_key = sanitize_text_field( (string) ( $payload['__delivery_key'] ?? wp_generate_uuid4() ) );
        $attempt      = max( 1, (int) ( $payload['__attempt_count'] ?? 1 ) );
        $body_payload = $payload;

        unset( $body_payload['__delivery_key'], $body_payload['__attempt_count'] );

        $body = [
            'event'     => $event_type,
            'timestamp' => time(),
            'data'      => $body_payload,
        ];

        $json_body  = wp_json_encode( $body );
        $signature  = hash_hmac( 'sha256', (string) $json_body, (string) ( $webhook['secret'] ?? '' ) );
        $headers    = [
            'Content-Type'       => 'application/json',
            'X-Plugin-Signature' => $signature,
        ];
        $timeout    = max( 1, (int) ( $webhook['timeout_seconds'] ?? 10 ) );
        $start      = microtime( true );
        $response   = wp_remote_post(
            (string) ( $webhook['url'] ?? '' ),
            [
                'headers' => $headers,
                'body'    => $json_body,
                'timeout' => $timeout,
            ]
        );
        $duration   = (int) round( ( microtime( true ) - $start ) * 1000 );
        $success    = ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) >= 200 && (int) wp_remote_retrieve_response_code( $response ) < 300;
        $resp_code  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
        $resp_body  = is_wp_error( $response ) ? $response->get_error_message() : (string) wp_remote_retrieve_body( $response );

        $this->deliveries->insert(
            [
                'webhook_id'    => $webhook_id,
                'event_type'    => $event_type,
                'delivery_key'  => $delivery_key,
                'status'        => $success ? 'success' : 'failed',
                'attempt_count' => $attempt,
                'response_code' => $resp_code,
                'response_body' => $resp_body,
                'duration_ms'   => $duration,
                'payload'       => $body,
                'headers'       => $headers,
                'metadata'      => [
                    'url' => (string) ( $webhook['url'] ?? '' ),
                ],
                'created_at'    => current_time( 'mysql' ),
                'updated_at'    => current_time( 'mysql' ),
            ]
        );

        if ( ! $success && $attempt < max( 0, (int) ( $webhook['retry_count'] ?? 0 ) ) + 1 ) {
            $delay = $this->retry_delay_seconds( $attempt );

            $retry_payload = $payload;
            $retry_payload['__attempt_count'] = $attempt + 1;

            wp_schedule_single_event(
                time() + $delay,
                WebhookManagerModule::DELIVERY_HOOK,
                [ $webhook_id, $event_type, $retry_payload ]
            );
        }

        return [
            'success'       => $success,
            'response_code' => $resp_code,
            'response_body' => $resp_body,
            'duration_ms'   => $duration,
        ];
    }

    private function retry_delay_seconds( int $attempt ): int {
        return match ( $attempt ) {
            1 => 5 * MINUTE_IN_SECONDS,
            2 => 15 * MINUTE_IN_SECONDS,
            default => 60 * MINUTE_IN_SECONDS,
        };
    }
}
