<?php
/**
 * Mollie API client.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\gateway_mollie;

use SubscriptionPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MollieGatewayClient {

    private Plugin $plugin;

    public function __construct( Plugin $plugin ) {
        $this->plugin = $plugin;
    }

    public function create_customer( array $data ): array {
        return $this->request( 'POST', '/customers', $data );
    }

    public function create_subscription( string $customer_id, array $data ): array {
        return $this->request( 'POST', '/customers/' . rawurlencode( $customer_id ) . '/subscriptions', $data );
    }

    public function cancel_subscription( string $customer_id, string $subscription_id ): array {
        return $this->request( 'DELETE', '/customers/' . rawurlencode( $customer_id ) . '/subscriptions/' . rawurlencode( $subscription_id ) );
    }

    public function create_payment( array $data ): array {
        return $this->request( 'POST', '/payments', $data );
    }

    public function get_payment( string $payment_id ): array {
        return $this->request( 'GET', '/payments/' . rawurlencode( $payment_id ) );
    }

    public function create_refund( string $payment_id, array $data ): array {
        return $this->request( 'POST', '/payments/' . rawurlencode( $payment_id ) . '/refunds', $data );
    }

    public function list_payment_methods( array $data = [] ): array {
        return $this->request( 'GET', '/methods', $data );
    }

    private function request( string $method, string $path, array $data = [] ): array {
        $api_key = (string) $this->plugin->settings->get_option( 'mollie_api_key', '' );

        if ( '' === $api_key ) {
            throw new \RuntimeException( __( 'Mollie API key is not configured.', 'subscriptionpro' ) );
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

        $url = 'https://api.mollie.com/v2' . $path;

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
                        __( 'Mollie API request failed with HTTP %d.', 'subscriptionpro' ),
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
        if ( ! empty( $body['detail'] ) && is_string( $body['detail'] ) ) {
            return $body['detail'];
        }

        if ( ! empty( $body['title'] ) && is_string( $body['title'] ) ) {
            return $body['title'];
        }

        if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
            return $body['message'];
        }

        return $fallback;
    }
}
