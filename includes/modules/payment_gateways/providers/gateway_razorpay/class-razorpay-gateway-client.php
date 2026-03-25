<?php
/**
 * Razorpay API client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_razorpay;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RazorpayGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function create_plan( array $data ): array {
        return $this->request( 'POST', '/plans', $data );
    }

    public function create_subscription( array $data ): array {
        return $this->request( 'POST', '/subscriptions', $data );
    }

    public function cancel_subscription( string $subscription_id, bool $cancel_at_cycle_end = false ): array {
        return $this->request(
            'POST',
            '/subscriptions/' . rawurlencode( $subscription_id ) . '/cancel',
            [
                'cancel_at_cycle_end' => $cancel_at_cycle_end ? 1 : 0,
            ]
        );
    }

    public function create_order( array $data ): array {
        return $this->request( 'POST', '/orders', $data );
    }

    public function verify_payment_signature( string $order_id, string $payment_id, string $signature ): bool {
        $expected = hash_hmac( 'sha256', $order_id . '|' . $payment_id, (string) $this->plugin->settings->get_option( 'razorpay_key_secret', '' ) );

        return hash_equals( $expected, $signature );
    }

    public function fetch_subscription( string $subscription_id ): array {
        return $this->request( 'GET', '/subscriptions/' . rawurlencode( $subscription_id ) );
    }

    public function create_refund( string $payment_id, array $data ): array {
        return $this->request( 'POST', '/payments/' . rawurlencode( $payment_id ) . '/refund', $data );
    }

    private function request( string $method, string $path, array $data = [] ): array {
        $key_id     = (string) $this->plugin->settings->get_option( 'razorpay_key_id', '' );
        $key_secret = (string) $this->plugin->settings->get_option( 'razorpay_key_secret', '' );

        if ( '' === $key_id || '' === $key_secret ) {
            throw new \RuntimeException( __( 'Razorpay credentials are not configured.', 'subscriptionpro' ) );
        }

        $args = [
            'method'  => strtoupper( $method ),
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode( $key_id . ':' . $key_secret ),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
        ];

        $url = 'https://api.razorpay.com/v1' . $path;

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
                        __( 'Razorpay API request failed with HTTP %d.', 'subscriptionpro' ),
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
        if ( ! empty( $body['error']['description'] ) && is_string( $body['error']['description'] ) ) {
            return $body['error']['description'];
        }

        if ( ! empty( $body['error']['reason'] ) && is_string( $body['error']['reason'] ) ) {
            return $body['error']['reason'];
        }

        if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
            return $body['message'];
        }

        return $fallback;
    }
}
