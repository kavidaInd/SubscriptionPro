<?php
/**
 * Paddle API client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paddle;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaddleGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function create_customer( array $data ): array {
        return $this->request( 'POST', '/customers', $data );
    }

    public function create_price( array $data ): array {
        return $this->request( 'POST', '/prices', $data );
    }

    public function create_subscription( array $data ): array {
        return $this->request( 'POST', '/subscriptions', $data );
    }

    public function cancel_subscription( string $subscription_id, string $effective_from = 'next_billing_period' ): array {
        return $this->request(
            'POST',
            '/subscriptions/' . rawurlencode( $subscription_id ) . '/cancel',
            [
                'effective_from' => in_array( $effective_from, [ 'immediately', 'next_billing_period' ], true ) ? $effective_from : 'next_billing_period',
            ]
        );
    }

    public function pause_subscription( string $subscription_id ): array {
        return $this->request(
            'POST',
            '/subscriptions/' . rawurlencode( $subscription_id ) . '/pause',
            [
                'effective_from' => 'immediately',
            ]
        );
    }

    public function resume_subscription( string $subscription_id ): array {
        return $this->request(
            'POST',
            '/subscriptions/' . rawurlencode( $subscription_id ) . '/resume',
            []
        );
    }

    public function update_subscription( string $subscription_id, array $data ): array {
        return $this->request( 'PATCH', '/subscriptions/' . rawurlencode( $subscription_id ), $data );
    }

    public function generate_checkout_url( array $data ): array {
        return $this->request( 'POST', '/transactions', $data );
    }

    public function issue_credit( array $data ): array {
        return $this->request( 'POST', '/adjustments', $data );
    }

    public function get_js_sdk_url(): string {
        return $this->is_sandbox() ? 'https://sandbox-cdn.paddle.com/paddle/v2/paddle.js' : 'https://cdn.paddle.com/paddle/v2/paddle.js';
    }

    public function get_api_base_url(): string {
        return $this->is_sandbox() ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';
    }

    private function request( string $method, string $path, array $data = [] ): array {
        $api_key = (string) $this->plugin->settings->get_option( 'paddle_api_key', '' );

        if ( '' === $api_key ) {
            throw new \RuntimeException( __( 'Paddle API key is not configured.', 'subscriptionpro' ) );
        }

        $args = [
            'method'  => strtoupper( $method ),
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
        ];

        $url = $this->get_api_base_url() . $path;

        if ( 'GET' === $args['method'] && ! empty( $data ) ) {
            $url = add_query_arg( $this->sanitize_query_args( $data ), $url );
        } elseif ( ! empty( $data ) ) {
            $args['body'] = wp_json_encode( $data );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( $response->get_error_message() );
        }

        $status_code = (int) wp_remote_retrieve_response_code( $response );
        $body        = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $body        = is_array( $body ) ? $body : [];

        if ( $status_code < 200 || $status_code >= 300 ) {
            throw new \RuntimeException(
                $this->resolve_error_message(
                    $body,
                    sprintf(
                        /* translators: %d: HTTP status code */
                        __( 'Paddle API request failed with HTTP %d.', 'subscriptionpro' ),
                        $status_code
                    )
                )
            );
        }

        return $body;
    }

    private function sanitize_query_args( array $data ): array {
        $clean = [];

        foreach ( $data as $key => $value ) {
            if ( is_scalar( $value ) ) {
                $clean[ (string) $key ] = (string) $value;
            }
        }

        return $clean;
    }

    private function resolve_error_message( array $body, string $fallback ): string {
        if ( ! empty( $body['error']['detail'] ) && is_string( $body['error']['detail'] ) ) {
            return $body['error']['detail'];
        }

        if ( ! empty( $body['error']['errors'][0]['detail'] ) && is_string( $body['error']['errors'][0]['detail'] ) ) {
            return $body['error']['errors'][0]['detail'];
        }

        if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
            return $body['message'];
        }

        return $fallback;
    }

    private function is_sandbox(): bool {
        return (bool) $this->plugin->settings->get_option( 'paddle_sandbox_mode', true );
    }
}
