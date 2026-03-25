<?php
/**
 * PayPal API client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_paypal;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PayPalGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function get_access_token(): string {
        $cache_key = 'subscriptionpro_paypal_access_token_' . ( $this->is_sandbox() ? 'sandbox' : 'live' );
        $cached    = get_transient( $cache_key );

        if ( is_string( $cached ) && '' !== $cached ) {
            return $cached;
        }

        $client_id     = (string) $this->plugin->settings->get_option( 'paypal_client_id', '' );
        $client_secret = (string) $this->plugin->settings->get_option( 'paypal_client_secret', '' );

        if ( '' === $client_id || '' === $client_secret ) {
            throw new \RuntimeException( __( 'PayPal credentials are not configured.', 'subscriptionpro' ) );
        }

        $response = wp_remote_post(
            $this->get_api_base_url() . '/v1/oauth2/token',
            [
                'timeout' => 30,
                'headers' => [
                    'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $client_secret ),
                    'Accept'        => 'application/json',
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                'body'    => [
                    'grant_type' => 'client_credentials',
                ],
            ]
        );

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( $response->get_error_message() );
        }

        $status_code = (int) wp_remote_retrieve_response_code( $response );
        $body        = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $body        = is_array( $body ) ? $body : [];

        if ( $status_code < 200 || $status_code >= 300 || empty( $body['access_token'] ) ) {
            throw new \RuntimeException( $this->resolve_error_message( $body, __( 'Unable to fetch a PayPal access token.', 'subscriptionpro' ) ) );
        }

        $token      = (string) $body['access_token'];
        $expires_in = max( 300, (int) ( $body['expires_in'] ?? 32400 ) - 120 );

        set_transient( $cache_key, $token, $expires_in );

        return $token;
    }

    public function create_product( array $data ): array {
        return $this->request( 'POST', '/v1/catalogs/products', $data );
    }

    public function create_plan( array $data ): array {
        return $this->request( 'POST', '/v1/billing/plans', $data );
    }

    public function create_subscription( array $data ): array {
        return $this->request( 'POST', '/v1/billing/subscriptions', $data );
    }

    public function cancel_subscription( string $subscription_id, string $reason = '' ): array {
        return $this->request(
            'POST',
            '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) . '/cancel',
            [ 'reason' => $reason ]
        );
    }

    public function suspend_subscription( string $subscription_id, string $reason = '' ): array {
        return $this->request(
            'POST',
            '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) . '/suspend',
            [ 'reason' => $reason ]
        );
    }

    public function activate_subscription( string $subscription_id, string $reason = '' ): array {
        return $this->request(
            'POST',
            '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) . '/activate',
            [ 'reason' => $reason ]
        );
    }

    public function capture_order( string $order_id ): array {
        return $this->request( 'POST', '/v2/checkout/orders/' . rawurlencode( $order_id ) . '/capture', [] );
    }

    public function create_order( array $data ): array {
        return $this->request( 'POST', '/v2/checkout/orders', $data );
    }

    public function refund_capture( string $capture_id, array $data ): array {
        return $this->request( 'POST', '/v2/payments/captures/' . rawurlencode( $capture_id ) . '/refund', $data );
    }

    public function get_subscription_details( string $subscription_id ): array {
        return $this->request( 'GET', '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) );
    }

    public function verify_webhook_signature( array $data ): array {
        return $this->request( 'POST', '/v1/notifications/verify-webhook-signature', $data );
    }

    public function get_api_base_url(): string {
        return $this->is_sandbox() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    public function get_js_sdk_url(): string {
        return $this->is_sandbox() ? 'https://www.sandbox.paypal.com/sdk/js' : 'https://www.paypal.com/sdk/js';
    }

    private function is_sandbox(): bool {
        return (bool) $this->plugin->settings->get_option( 'paypal_sandbox_mode', true );
    }

    private function request( string $method, string $path, array $data = [] ): array {
        $args = [
            'method'  => strtoupper( $method ),
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->get_access_token(),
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
            throw new \RuntimeException( $this->resolve_error_message( $body, sprintf( __( 'PayPal API request failed with HTTP %d.', 'subscriptionpro' ), $status_code ) ) );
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
        if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
            return $body['message'];
        }

        if ( ! empty( $body['details'][0]['description'] ) && is_string( $body['details'][0]['description'] ) ) {
            return $body['details'][0]['description'];
        }

        if ( ! empty( $body['error_description'] ) && is_string( $body['error_description'] ) ) {
            return $body['error_description'];
        }

        return $fallback;
    }
}
