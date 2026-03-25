<?php
/**
 * Billing webhook controller.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\billing_core;

use SubscriptionPro\Plugin;
use SubscriptionPro\modules\billing_core\db\WebhookEventsTable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookController {

    private Plugin $plugin;

    private WebhookEventsTable $events;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
        $this->events = new WebhookEventsTable();
    }

    public function handle( string $gateway ): void {
        $raw_body   = file_get_contents( 'php://input' );
        $payload    = json_decode( (string) $raw_body, true );
        $payload    = is_array( $payload ) ? $payload : [];
        $event_id   = $this->resolve_event_id( $payload );
        $event_type = sanitize_text_field( (string) ( $payload['type'] ?? $payload['event_type'] ?? 'unknown' ) );

        if ( '' !== $event_id ) {
            $existing = $this->events->find_where(
                [
                    'gateway'  => sanitize_key( $gateway ),
                    'event_id' => $event_id,
                ],
                1,
                0
            );

            if ( ! empty( $existing ) ) {
                status_header( 200 );
                wp_send_json(
                    [
                        'status'   => 'already_processed',
                        'event_id' => $event_id,
                    ],
                    200
                );
                return;
            }
        } else {
            $event_id = wp_generate_uuid4();
        }

        $row_id = $this->events->insert(
            [
                'gateway'    => sanitize_key( $gateway ),
                'event_id'   => $event_id,
                'event_type' => $event_type,
                'payload'    => $payload,
                'processed'  => 0,
            ]
        );

        $handler = apply_filters(
            'subscriptionpro/gateways/webhook_handler/' . sanitize_key( $gateway ),
            null,
            sanitize_key( $gateway ),
            $payload,
            $this->plugin
        );

        if ( ! is_object( $handler ) || ! method_exists( $handler, 'handle' ) ) {
            if ( $row_id > 0 ) {
                $this->events->update(
                    $row_id,
                    [
                        'response_code' => 400,
                        'error_message' => __( 'No webhook handler was registered for this gateway.', 'subscriptionpro' ),
                    ]
                );
            }

            status_header( 400 );
            wp_send_json(
                [
                    'status'  => 'error',
                    'message' => __( 'Webhook handler not found.', 'subscriptionpro' ),
                ],
                400
            );
        }

        try {
            $handler->handle( $payload );

            if ( $row_id > 0 ) {
                $this->events->update(
                    $row_id,
                    [
                        'processed'     => 1,
                        'processed_at'  => gmdate( 'Y-m-d H:i:s' ),
                        'response_code' => 200,
                        'error_message' => '',
                    ]
                );
            }

            status_header( 200 );
            wp_send_json(
                [
                    'status'   => 'processed',
                    'event_id' => $event_id,
                ],
                200
            );
        } catch ( \Throwable $throwable ) {
            if ( $row_id > 0 ) {
                $this->events->update(
                    $row_id,
                    [
                        'response_code' => 500,
                        'error_message' => $throwable->getMessage(),
                    ]
                );
            }

            status_header( 500 );
            wp_send_json(
                [
                    'status'  => 'error',
                    'message' => $throwable->getMessage(),
                ],
                500
            );
        }
    }

    private function resolve_event_id( array $payload ): string {
        $headers = function_exists( 'getallheaders' ) ? getallheaders() : [];

        $header_candidates = [
            $headers['X-Event-Id'] ?? null,
            $headers['Stripe-Signature'] ?? null,
            $headers['Paypal-Transmission-Id'] ?? null,
            $headers['X-Razorpay-Event-Id'] ?? null,
        ];

        foreach ( $header_candidates as $candidate ) {
            if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
                return sanitize_text_field( trim( $candidate ) );
            }
        }

        return sanitize_text_field( (string) ( $payload['id'] ?? $payload['event_id'] ?? '' ) );
    }
}
